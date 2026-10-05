<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Payment;
use App\Entities\Subscription;
use App\Models\PaymentModel;
use App\Models\SubscriptionModel;
use App\Services\Payments\RecurringGatewayInterface;
use Config\Payments;
use Throwable;

/**
 * Cobro recurrente de planes (renovación automática), independiente del proveedor.
 *
 * Ciclo: al vencer el período se cobra el medio de pago guardado. Si el cobro es rechazado se reintenta en los días
 * que indica Config\Payments::$renewalRetryDays (por defecto +3 y +7 días tras el vencimiento): la suscripción queda
 * "past_due" conservando sus beneficios (Subscription::isActive) y se avisa al cliente cada vez. Agotados los reintentos
 * se desactiva la renovación automática y el plan deja de estar vigente. Si el cliente registra una tarjeta nueva, los
 * intentos se reinician y se cobra al tiro.
 *
 * Garantías:
 *  - Nunca se cobra dos veces el mismo intento: el cobro se prepara dentro de una transacción con la fila de la
 *    suscripción bloqueada (FOR UPDATE) y un cobro "pendiente" vigente impide iniciar otro. Los cobros llevan un id
 *    único (YBR-<suscripción>-<fecha de vencimiento>-<n.º de cobro>).
 *  - Un rechazo consume un intento; una falla de comunicación con el proveedor NO: se reintenta en una hora.
 *  - Se cobra el precio con el que el cliente se suscribió (price_at_signup).
 *  - Si el proceso se cae entre el cobro y el registro del resultado, el siguiente ciclo concilia consultando al
 *    proveedor (RecurringGatewayInterface::lookupCharge).
 */
class SubscriptionBillingService
{
    /** Espera tras una falla de comunicación (no cuenta como intento). */
    private const OUTAGE_RETRY_SECONDS = 3600;

    /** Un cobro "pendiente" más antiguo que esto se concilia con el proveedor. */
    private const STALE_PENDING_SECONDS = 900;

    /** Un cobro que el proveedor sigue sin confirmar después de este tiempo se da por no cobrado (para no quedar trabado). */
    private const ABANDON_PENDING_SECONDS = 172800;

    /**
     * Cobra todas las renovaciones vencidas (la llama app:maintenance).
     *
     * @return array{charged: int, failed: int, errors: int, skipped: int}
     */
    public function renewDue(int $limit = 200): array
    {
        $stats = ['charged' => 0, 'failed' => 0, 'errors' => 0, 'skipped' => 0];

        $due = model(SubscriptionModel::class)->whereIn('status', ['active', 'past_due'])->where('auto_renew', 1)->where('cancel_at_period_end', 0)
            ->where('payment_method_id IS NOT NULL', null, false)->where('current_period_end <=', now_db())
            ->groupStart()->where('next_renewal_attempt_at', null)->orWhere('next_renewal_attempt_at <=', now_db())->groupEnd()
            ->orderBy('current_period_end')->findAll($limit);

        foreach ($due as $sub) {
            try {
                $result = $this->renew($sub);
            } catch (Throwable $e) {
                log_message('error', "Renovación de la suscripción {$sub->id} falló: " . $e->getMessage());
                $result = 'error';
            }

            $stats[match ($result) {
                'paid' => 'charged', 'failed' => 'failed', 'error' => 'errors', default => 'skipped',
            }]++;
        }

        return $stats;
    }

    /** Hace el intento de cobro que corresponde ahora mismo (p. ej. el cliente acaba de registrar una tarjeta nueva). */
    public function retryNow(int $subscriptionId): ?string
    {
        $sub = model(SubscriptionModel::class)->find($subscriptionId);
        if ($sub === null || ! $sub->auto_renew || $sub->payment_method_id === null || ! in_array($sub->status, ['active', 'past_due'], true)) {
            return null;
        }

        // Si el período aún no vence se cobrará a su hora.
        if ($sub->current_period_end === null || $sub->current_period_end->getTimestamp() > time()) {
            return null;
        }

        model(SubscriptionModel::class)->update($sub->id, ['next_renewal_attempt_at' => null]);

        return $this->renew(model(SubscriptionModel::class)->find($sub->id));
    }

    /**
     * Un intento de cobro.
     *
     * @return string paid | failed | error | skipped
     */
    public function renew(Subscription $sub): string
    {
        $methods = service('paymentMethods');
        $method  = $sub->payment_method_id !== null ? $methods->find($sub->payment_method_id, $sub->user_id) : null;

        if ($method === null) {
            $this->giveUp($sub, 'No encontramos el medio de pago guardado.');

            return 'skipped';
        }

        try {
            $gateway = service('payments')->gateway((string) $method['provider']);
        } catch (Throwable $e) {
            log_message('error', 'Renovación sin pasarela utilizable: ' . $e->getMessage());

            return 'error';
        }

        $token = $methods->token((int) $method['id']);
        if (! $gateway instanceof RecurringGatewayInterface || $token === null) {
            $this->giveUp($sub, 'El medio de pago ya no se puede usar para cobros automáticos.');

            return 'skipped';
        }

        $plan = service('plans')->find($sub->plan_id);
        if ($plan === null) {
            return 'skipped';
        }

        // Se prepara el cobro bajo bloqueo de la suscripción: dos procesos a la vez no pueden cobrar el mismo intento.
        $prepared = $this->prepare($sub, $plan, $gateway->name(), (int) $method['id']);
        if (! $prepared['payment'] instanceof Payment) {
            return $prepared['outcome'];
        }

        $payment = $prepared['payment'];
        $attempt = (int) $payment->metadata['attempt'];
        $user    = service('users')->find($sub->user_id);

        try {
            $result = $gateway->chargeStoredMethod($token, $payment, ['description' => "Plan {$plan->name} · renovación", 'email' => $user?->email, 'reference' => $payment->transaction_id]);
        } catch (Throwable $e) {
            // No se pudo hablar con el proveedor: no es un rechazo, y el cobro PUDO haberse hecho igual (tiempo agotado
            // después de que el banco aprobó). Por eso NO se da por fallido: queda «pendiente» y el próximo ciclo lo
            // concilia con el proveedor (lookupCharge) antes de cobrar de nuevo. Evita cobrar dos veces.
            log_message('error', "Cobro {$payment->transaction_id}: sin respuesta del proveedor: " . $e->getMessage());
            model(SubscriptionModel::class)->update($sub->id, ['status' => 'past_due', 'next_renewal_attempt_at' => now_db(self::OUTAGE_RETRY_SECONDS)]);

            return 'error';
        }

        if ($result['status'] === 'pending') {
            // El proveedor aún no confirma el cobro (se resuelve de forma asíncrona): se espera y se concilia después.
            model(SubscriptionModel::class)->update($sub->id, ['status' => 'past_due', 'next_renewal_attempt_at' => now_db(self::STALE_PENDING_SECONDS + 60)]);

            return 'skipped';
        }

        if ($result['status'] === 'paid') {
            service('payments')->settle($payment->transaction_id, 'paid', $result['provider_reference']);

            return 'paid';
        }

        $reason = (string) ($result['failure_reason'] ?? 'Cobro rechazado');
        service('payments')->settle($payment->transaction_id, 'failed', $result['provider_reference'], ['failure' => $reason]);
        $this->scheduleRetry(model(SubscriptionModel::class)->find($sub->id), $attempt, $reason);

        return 'failed';
    }

    // ------------------------------------------------------------------
    // Preparación del cobro
    // ------------------------------------------------------------------

    /**
     * Crea el pago "pendiente" de este intento, o decide que no corresponde cobrar.
     *
     * @return array{payment: ?Payment, outcome: string}
     */
    private function prepare(Subscription $sub, \App\Entities\Plan $plan, string $provider, int $methodId): array
    {
        $db = db_connect();
        $db->transStart();
        $db->query('SELECT id FROM subscriptions WHERE id = ? FOR UPDATE', [$sub->id]);

        // Con la fila bloqueada se revisa de nuevo (otro proceso pudo haberla resuelto mientras esperábamos).
        $fresh = model(SubscriptionModel::class)->find($sub->id);
        if ($fresh === null || ! $fresh->auto_renew || ! in_array($fresh->status, ['active', 'past_due'], true) || $fresh->current_period_end->getTimestamp() > time()
            || ($fresh->next_renewal_attempt_at !== null && $fresh->next_renewal_attempt_at->getTimestamp() > time())) {
            $db->transComplete();

            return ['payment' => null, 'outcome' => 'skipped'];
        }

        $prefix = sprintf('YBR-%d-%s-', $fresh->id, date('Ymd', $fresh->current_period_end->getTimestamp()));
        $model  = model(PaymentModel::class);

        $pending = $model->like('transaction_id', $prefix, 'after')->where('status', 'pending')->first();
        if ($pending !== null) {
            $db->transComplete();

            return ['payment' => null, 'outcome' => $this->reconcile($fresh, $pending, service('payments')->gateway($provider))];
        }

        $sequence    = $model->like('transaction_id', $prefix, 'after')->countAllResults() + 1;
        $attempt     = $fresh->renewal_attempts + 1;
        $cycleLabel  = $fresh->billing_cycle === 'yearly' ? 'anual' : 'mensual';
        $paymentId   = $model->insert([
            'transaction_id' => $prefix . $sequence, 'user_id' => $fresh->user_id, 'purpose' => 'subscription', 'plan_id' => $plan->id, 'subscription_id' => $fresh->id,
            'provider' => $provider, 'amount' => $fresh->price_at_signup, 'currency' => $fresh->currency ?: 'CLP', 'status' => 'pending',
            'metadata' => ['description' => "Plan {$plan->name} ({$cycleLabel}) · renovación", 'renewal_of' => $fresh->id, 'attempt' => $attempt, 'cycle' => $fresh->billing_cycle, 'payment_method_id' => $methodId],
        ], true);

        $db->transComplete();

        if ($paymentId === false || (int) $paymentId === 0 || ! $db->transStatus()) {
            return ['payment' => null, 'outcome' => 'skipped'];
        }

        return ['payment' => $model->find((int) $paymentId), 'outcome' => 'prepared'];
    }

    // ------------------------------------------------------------------
    // Reintentos
    // ------------------------------------------------------------------

    /** Programa el siguiente intento según el calendario de reintentos, o desiste si se agotaron. */
    private function scheduleRetry(Subscription $sub, int $attempt, string $reason): void
    {
        $retryDays = array_values(config(Payments::class)->renewalRetryDays);
        $total     = count($retryDays) + 1;
        $end       = $sub->current_period_end->getTimestamp();

        if ($attempt <= count($retryDays)) {
            $next = max($end + $retryDays[$attempt - 1] * 86400, time() + 60);
            model(SubscriptionModel::class)->update($sub->id, ['status' => 'past_due', 'renewal_attempts' => $attempt, 'next_renewal_attempt_at' => date('Y-m-d H:i:s', $next)]);
            service('notifications')->notify($sub->user_id, 'renewal', [
                'title' => "No pudimos cobrar tu renovación (intento {$attempt} de {$total})",
                'body'  => 'Volveremos a intentarlo el ' . date_es(date('Y-m-d', $next)) . '. Para evitar que tu plan se desactive, actualiza tu medio de pago.',
                'url'   => site_url('cuenta/plan'),
            ]);
            service('audit')->log('renewal_failed', 'subscription', $sub->id, [], ['attempt' => $attempt, 'reason' => $reason], [], $sub->user_id);

            return;
        }

        model(SubscriptionModel::class)->update($sub->id, ['status' => 'past_due', 'auto_renew' => 0, 'renewal_attempts' => $attempt, 'next_renewal_attempt_at' => null]);
        service('notifications')->notify($sub->user_id, 'renewal', [
            'title' => 'No pudimos renovar tu plan',
            'body'  => "Agotamos los {$total} intentos de cobro. Desactivamos la renovación automática: tu plan se desactivará en los próximos días. Puedes reactivarlo cuando quieras.",
            'url'   => site_url('planes'),
        ]);
        service('audit')->log('renewal_given_up', 'subscription', $sub->id, [], ['attempts' => $attempt, 'reason' => $reason], [], $sub->user_id);
    }

    /** Se desactiva la renovación automática por un problema con el medio de pago, avisando al cliente. */
    private function giveUp(Subscription $sub, string $reason): void
    {
        model(SubscriptionModel::class)->update($sub->id, ['auto_renew' => 0, 'payment_method_id' => null, 'next_renewal_attempt_at' => null, 'renewal_attempts' => 0]);
        service('notifications')->notify($sub->user_id, 'renewal', [
            'title' => 'Desactivamos la renovación automática',
            'body'  => $reason . ' Registra un medio de pago nuevo para volver a activarla.',
            'url'   => site_url('cuenta/plan'),
        ]);
        service('audit')->log('renewal_given_up', 'subscription', $sub->id, [], ['reason' => $reason], [], $sub->user_id);
    }

    /**
     * Cobro que quedó "pendiente" (el proceso se cayó): se consulta al proveedor para cerrar el intento.
     */
    private function reconcile(Subscription $sub, Payment $pending, \App\Services\Payments\PaymentGatewayInterface $gateway): string
    {
        $age = time() - ($pending->created_at?->getTimestamp() ?? time());
        if ($age < self::STALE_PENDING_SECONDS || ! $gateway instanceof RecurringGatewayInterface) {
            return 'skipped';   // seguramente otro proceso lo está resolviendo ahora
        }

        $result = $gateway->lookupCharge($pending->transaction_id);

        if ($result['status'] === 'paid') {
            service('payments')->settle($pending->transaction_id, 'paid', $result['provider_reference']);

            return 'paid';
        }

        if ($result['status'] === 'failed') {
            $reason = (string) ($result['failure_reason'] ?? 'Cobro no confirmado');
            service('payments')->settle($pending->transaction_id, 'failed', $result['provider_reference'], ['failure' => $reason]);
            $this->scheduleRetry($sub, (int) ($pending->metadata['attempt'] ?? $sub->renewal_attempts + 1), $reason);

            return 'failed';
        }

        // Sigue sin confirmarse. Pasados dos días se da por no cobrado: así la suscripción no queda trabada para siempre.
        if ($age > self::ABANDON_PENDING_SECONDS) {
            service('payments')->settle($pending->transaction_id, 'failed', null, ['failure' => 'El proveedor no confirmó el cobro']);
            $this->scheduleRetry($sub, (int) ($pending->metadata['attempt'] ?? $sub->renewal_attempts + 1), 'El proveedor no confirmó el cobro');

            return 'failed';
        }

        return 'skipped';
    }
}
