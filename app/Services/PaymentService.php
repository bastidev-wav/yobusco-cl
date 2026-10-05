<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Payment;
use App\Entities\Plan;
use App\Entities\User;
use App\Models\PaymentModel;
use App\Services\Payments\BrowserReturnInterface;
use App\Services\Payments\GatewayFactory;
use App\Services\Payments\GatewayNotConfiguredException;
use App\Services\Payments\IgnoredNotificationException;
use App\Services\Payments\InvalidNotificationException;
use App\Services\Payments\PaymentGatewayInterface;
use App\Services\Payments\RecurringGatewayInterface;
use Throwable;

/**
 * Orquesta pagos: crea la transacción, delega el cobro a la pasarela configurada y
 * "liquida" el resultado de forma idempotente (activa plan / abona créditos).
 * Registra: transaction_id, user_id, amount, currency, status, provider, metadata.
 */
class PaymentService
{
    public function __construct(private readonly ?GatewayFactory $factory = null)
    {
    }

    public function gateway(?string $driver = null): PaymentGatewayInterface
    {
        return ($this->factory ?? new GatewayFactory())->make($driver);
    }

    public function isAvailable(): bool
    {
        return ($this->factory ?? new GatewayFactory())->isAvailable();
    }

    /**
     * Estado de cada proveedor para el panel de administración (sin revelar credenciales): habilitado, con credenciales,
     * entorno y si permite renovación automática. Qué falta se indica con el nombre de la variable de `.env`.
     *
     * @return list<array{code: string, label: string, enabled: bool, configured: bool, available: bool, recurring: bool, environment: string, missing: list<string>}>
     */
    public function providerStatus(): array
    {
        $factory = $this->factory ?? new GatewayFactory();
        $c       = $factory->config();
        $enabled = $factory->enabled();
        $out     = [];

        $required = [
            'webpay'      => ['payments.webpayCommerceCode' => $c->webpayCommerceCode, 'payments.webpayApiKey' => $c->webpayApiKey],
            'flow'        => ['payments.flowApiKey' => $c->flowApiKey, 'payments.flowSecretKey' => $c->flowSecretKey],
            'mercadopago' => ['payments.mercadopagoAccessToken' => $c->mercadopagoAccessToken],
            'mock'        => [],
        ];

        foreach ($c->providers as $code => $meta) {
            if ($code === 'mock' && ! in_array('mock', $enabled, true)) {
                continue;   // el sandbox solo se muestra si alguien lo habilitó a propósito
            }

            $configured = $factory->isConfigured($code);
            $recurring  = false;
            if ($configured) {
                try {
                    $gateway   = $factory->make($code);
                    $recurring = $gateway instanceof RecurringGatewayInterface && $gateway->supportsRecurring();
                } catch (GatewayNotConfiguredException) {
                    $configured = false;
                }
            }

            $environment = match ($code) {
                'webpay'      => $c->webpayEnvironment !== '' ? $c->webpayEnvironment : (ENVIRONMENT === 'production' ? 'production' : 'integration'),
                'flow'        => $c->flowEnvironment !== '' ? $c->flowEnvironment : (ENVIRONMENT === 'production' ? 'production' : 'sandbox'),
                'mercadopago' => str_starts_with($c->mercadopagoAccessToken, 'TEST-') ? 'test' : 'production',
                default       => 'sandbox',
            };

            $out[] = [
                'code' => $code, 'label' => (string) ($meta['label'] ?? $code), 'enabled' => in_array($code, $enabled, true), 'configured' => $configured,
                'available' => in_array($code, $enabled, true) && $configured, 'recurring' => $recurring, 'environment' => $environment,
                'missing' => array_keys(array_filter($required[$code] ?? [], static fn (string $v): bool => $v === '')),
            ];
        }

        return $out;
    }

    /** @return list<string> proveedores habilitados en `payments.driver` (tengan o no credenciales) */
    public function enabledProviders(): array
    {
        return ($this->factory ?? new GatewayFactory())->enabled();
    }

    /**
     * Proveedores que se le ofrecen hoy al cliente (habilitados y con credenciales), en orden.
     *
     * @param bool $recurringOnly solo los que pueden guardar una tarjeta y cobrarla sin el cliente (renovación automática)
     *
     * @return list<array{code: string, label: string, hint: string, recurring: bool}>
     */
    public function providers(bool $recurringOnly = false): array
    {
        $factory = $this->factory ?? new GatewayFactory();
        $out     = [];

        foreach ($factory->available() as $code) {
            try {
                $gateway = $factory->make($code);
            } catch (GatewayNotConfiguredException) {
                continue;
            }

            $recurring = $gateway instanceof RecurringGatewayInterface && $gateway->supportsRecurring();
            if ($recurringOnly && ! $recurring) {
                continue;
            }

            $meta  = $factory->config()->providers[$code] ?? [];
            $out[] = ['code' => $code, 'label' => (string) ($meta['label'] ?? $code), 'hint' => (string) ($meta['hint'] ?? ''), 'recurring' => $recurring];
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Inicio de compras
    // ------------------------------------------------------------------

    /**
     * @param string|null $provider proveedor elegido por el cliente (null = el primero disponible)
     *
     * @return array{ok: bool, error?: string, payment?: Payment, url?: string}
     */
    public function startPlanCheckout(User $user, Plan $plan, string $cycle = 'monthly', bool $autoRenew = false, ?string $provider = null): array
    {
        if ($autoRenew && ! $this->isRecurringAvailable()) {
            return ['ok' => false, 'error' => 'La renovación automática no está disponible con las pasarelas de pago actuales.'];
        }

        if ($plan->isFree()) {
            return ['ok' => false, 'error' => 'El plan Gratis no requiere pago.'];
        }

        if ($plan->is_custom_price) {
            return ['ok' => false, 'error' => 'Este plan es a medida. Contáctanos para cotizarlo.'];
        }

        $cycle  = $cycle === 'yearly' && $plan->price_yearly !== null ? 'yearly' : 'monthly';
        $amount = $cycle === 'yearly' ? (int) $plan->price_yearly : $plan->price_monthly;

        return $this->start($user, 'subscription', $amount, [
            'plan_id'     => $plan->id,
            'description' => 'Plan ' . $plan->name . ' (' . ($cycle === 'yearly' ? 'anual' : 'mensual') . ')',
            'meta'        => ['plan_code' => $plan->code, 'cycle' => $cycle] + ($autoRenew ? ['auto_renew' => true, 'save_method' => true] : []),
            'provider'    => $provider,
        ]);
    }

    /**
     * Pide al cliente registrar (o cambiar) el medio de pago de su renovación automática. No cobra nada: el proveedor
     * solo guarda la tarjeta y entrega un token. Al confirmarse se activa la renovación automática de la suscripción.
     *
     * @return array{ok: bool, error?: string, payment?: Payment, url?: string}
     */
    public function startCardUpdate(User $user, \App\Entities\Subscription $subscription, ?string $provider = null): array
    {
        if (! $this->isRecurringAvailable()) {
            return ['ok' => false, 'error' => 'La renovación automática no está disponible con las pasarelas de pago actuales.'];
        }

        if ($subscription->user_id !== $user->id || ! in_array($subscription->status, ['active', 'past_due'], true)) {
            return ['ok' => false, 'error' => 'No encontramos una suscripción vigente.'];
        }

        return $this->start($user, 'other', 0, [
            'description' => 'Método de pago para la renovación automática',
            'meta'        => ['card_update' => true, 'save_method' => true, 'subscription_id' => $subscription->id],
            'provider'    => $provider,
        ]);
    }

    /** ¿Alguna pasarela disponible puede guardar medios de pago y cobrarlos sin el cliente presente? */
    public function isRecurringAvailable(): bool
    {
        return $this->providers(true) !== [];
    }

    /**
     * @param array<string, mixed> $package fila de credit_packages
     *
     * @return array{ok: bool, error?: string, payment?: Payment, url?: string}
     */
    public function startCreditsCheckout(User $user, array $package, ?string $provider = null): array
    {
        if (empty($package['is_active'])) {
            return ['ok' => false, 'error' => 'Este paquete ya no está disponible.'];
        }

        return $this->start($user, 'credits', (int) $package['price_clp'], [
            'credit_package_id' => (int) $package['id'],
            'description'       => 'Paquete de créditos ' . $package['name'],
            'meta'              => ['credits' => (int) $package['credits'] + (int) $package['bonus_credits']],
            'provider'          => $provider,
        ]);
    }

    // ------------------------------------------------------------------
    // Resultado del pago
    // ------------------------------------------------------------------

    /**
     * Webhook/notificación del proveedor.
     *
     * @param array<string, mixed>  $payload
     * @param array<string, string> $headers
     *
     * @return array{ok: bool, error?: string, payment?: Payment, ignored?: bool}
     */
    public function handleNotification(string $provider, array $payload, array $headers = []): array
    {
        try {
            $data = $this->gateway($provider)->parseNotification($payload, $headers);
        } catch (IgnoredNotificationException) {
            return ['ok' => true, 'ignored' => true];   // aviso legítimo sin acción: se responde 200 para que no lo reintenten
        } catch (InvalidNotificationException|GatewayNotConfiguredException $e) {
            log_message('warning', 'Webhook de pago rechazado: ' . $e->getMessage());

            return ['ok' => false, 'error' => $e->getMessage()];
        }

        // Una notificación solo puede liquidar transacciones creadas con ese mismo proveedor.
        $existing = $this->find($data['transaction_id']);
        if ($existing !== null && $existing->provider !== $provider) {
            log_message('warning', "Webhook de pago rechazado: {$provider} notificó una transacción de {$existing->provider}.");

            return ['ok' => false, 'error' => 'La notificación no corresponde al proveedor de la transacción.'];
        }

        $payment = $this->settle($data['transaction_id'], $data['status'], $data['provider_reference'], ['notified_amount' => $data['amount'], 'method' => $data['method'] ?? null] + ($data['meta'] ?? []));

        return $payment === null ? ['ok' => false, 'error' => 'Transacción desconocida.'] : ['ok' => true, 'payment' => $payment];
    }

    /**
     * Liquida un pago de forma IDEMPOTENTE: si ya estaba en estado final no hace nada.
     *
     * @param array<string, mixed> $meta
     */
    public function settle(string $transactionId, string $status, ?string $providerRef = null, array $meta = []): ?Payment
    {
        $db = db_connect();
        $db->transStart();

        // Bloqueo de fila: dos notificaciones simultáneas no pueden acreditar dos veces.
        $row = $db->query('SELECT id FROM payments WHERE transaction_id = ? FOR UPDATE', [$transactionId])->getRowArray();
        if ($row === null) {
            $db->transComplete();

            return null;
        }

        $model   = model(PaymentModel::class);
        $payment = $model->find((int) $row['id']);

        if ($payment->isFinal()) {
            $db->transComplete();

            return $payment;
        }

        // Si el monto notificado no coincide, no se acredita.
        if ($status === 'paid' && isset($meta['notified_amount']) && $meta['notified_amount'] !== null && abs((float) $meta['notified_amount'] - $payment->amount) > 0.01) {
            $status = 'failed';
            $meta['failure'] = 'Monto notificado distinto al esperado';
        }

        // El token del medio de pago se guarda cifrado en payment_methods; en el pago solo queda su id.
        $method = is_array($meta['method'] ?? null) ? $meta['method'] : null;
        unset($meta['method']);
        if ($status === 'paid' && $method !== null && ! empty($method['token'])) {
            $meta['payment_method_id'] = service('paymentMethods')->store($payment->user_id, $payment->provider, $method);
        }

        $update = [
            'status'             => in_array($status, ['paid', 'failed', 'cancelled', 'pending', 'authorized'], true) ? $status : 'failed',
            'provider_reference' => $providerRef ?? $payment->provider_reference,
            'metadata'           => array_merge($payment->metadata ?? [], $meta),
        ];

        if ($status === 'paid') {
            $update['paid_at'] = now_db();
        }
        if ($status === 'failed' || $status === 'cancelled') {
            $update['failure_reason'] = mb_substr((string) ($meta['failure'] ?? ($status === 'cancelled' ? 'Cancelado por el usuario' : 'Pago rechazado')), 0, 255);
        }

        $model->update($payment->id, $update);
        $payment = $model->find($payment->id);

        if ($status === 'paid') {
            $this->fulfill($payment);
        }

        $db->transComplete();

        service('audit')->log('payment_' . $update['status'], 'payment', $payment->id, [], ['amount' => $payment->amount, 'provider' => $payment->provider], ['transaction_id' => $payment->transaction_id], $payment->user_id);

        if ($status === 'paid' && ! empty($payment->metadata['card_update']) && ! empty($payment->metadata['subscription_id'])) {
            try {
                service('billing')->retryNow((int) $payment->metadata['subscription_id']);
            } catch (Throwable $e) {
                log_message('error', 'No se pudo reintentar el cobro tras actualizar el medio de pago: ' . $e->getMessage());
            }
        }

        // El registro de una tarjeta ($0) no es una compra: no genera documento ni aviso de "pago recibido".
        if ($status === 'paid' && $payment->amount > 0) {
            $this->requestTaxDocument($payment);
            service('notifications')->notify($payment->user_id, 'payment', [
                'title' => 'Pago recibido',
                'body'  => 'Recibimos tu pago de ' . money($payment->amount) . '. ¡Gracias!',
                'url'   => site_url('cuenta/plan'),
                'data'  => ['transaction_id' => $payment->transaction_id, 'amount' => money($payment->amount), 'concept' => $payment->metadata['description'] ?? ''],
            ]);
        }

        return $payment;
    }

    public function find(string $transactionId): ?Payment
    {
        return model(PaymentModel::class)->where('transaction_id', $transactionId)->first();
    }

    /**
     * @return list<Payment>
     */
    public function history(int $userId, int $limit = 30): array
    {
        return model(PaymentModel::class)->where('user_id', $userId)->orderBy('id', 'DESC')->findAll($limit);
    }

    /**
     * Marca un pago como reembolsado (la devolución del dinero ocurre en el proveedor).
     * Si fueron créditos y el saldo alcanza, se descuentan.
     */
    public function refund(Payment $payment, int $adminId, string $reason): bool
    {
        if (! $payment->isPaid()) {
            return false;
        }

        model(PaymentModel::class)->update($payment->id, [
            'status'   => 'refunded',
            'metadata' => array_merge($payment->metadata ?? [], ['refund_reason' => $reason, 'refunded_by' => $adminId]),
        ]);

        if ($payment->purpose === 'credits' && ! empty($payment->metadata['credits'])) {
            $balance = service('credits')->balance($payment->user_id);
            $take    = min($balance, (int) $payment->metadata['credits']);
            if ($take > 0) {
                service('credits')->spend($payment->user_id, $take, 'Reembolso de compra ' . $payment->transaction_id, 'payment', $payment->id);
            }
        }

        if ($payment->purpose === 'subscription') {
            service('plans')->cancel($payment->user_id, false);
        }

        service('audit')->log('payment_refunded', 'payment', $payment->id, [], ['reason' => $reason], [], $adminId);

        try {
            service('taxDocuments')->onRefund(model(PaymentModel::class)->find($payment->id), $reason);
        } catch (Throwable $e) {
            log_message('error', 'No se pudo ajustar el documento tributario del pago ' . $payment->transaction_id . ': ' . $e->getMessage());
        }

        return true;
    }

    // ------------------------------------------------------------------
    // Internos
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $options plan_id, credit_package_id, description, meta
     *
     * @return array{ok: bool, error?: string, payment?: Payment, url?: string}
     */
    private function start(User $user, string $purpose, int $amount, array $options): array
    {
        try {
            $gateway = $this->checkoutGateway($options['provider'] ?? null, ! empty($options['meta']['save_method']));
        } catch (GatewayNotConfiguredException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }

        $model = model(PaymentModel::class);
        $id    = $model->insert([
            'transaction_id'    => 'YB-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(5))),
            'user_id'           => $user->id,
            'purpose'           => $purpose,
            'plan_id'           => $options['plan_id'] ?? null,
            'credit_package_id' => $options['credit_package_id'] ?? null,
            'provider'          => $gateway->name(),
            'amount'            => $amount,
            'currency'          => 'CLP',
            'status'            => 'pending',
            'metadata'          => ['description' => $options['description'] ?? ''] + ($options['meta'] ?? []),
            'ip'                => client_ip(),
        ], true);

        /** @var Payment $payment */
        $payment = $model->find($id);

        try {
            $checkout = $gateway->createCheckout($payment, [
                'description' => $options['description'] ?? '',
                'email'       => $user->email,
                'name'        => $user->fullName(),
                'return_url'  => site_url('pagos/retorno/' . $payment->transaction_id),
                'notify_url'  => site_url('pagos/webhook/' . $gateway->name()),
                'cancel_url'  => site_url('planes'),
                'save_method' => ! empty($options['meta']['save_method']),
            ]);
        } catch (Throwable $e) {
            $model->update($payment->id, ['status' => 'failed', 'failure_reason' => mb_substr($e->getMessage(), 0, 255)]);
            log_message('error', 'Error creando checkout (' . $gateway->name() . '): ' . $e->getMessage());

            return ['ok' => false, 'error' => 'No pudimos iniciar el pago. Intenta nuevamente en unos minutos.'];
        }

        // Datos que el proveedor pide recordar para el retorno (flujo usado, cliente creado...) y, si exige que el cliente
        // llegue por POST, el formulario que lo envia (lo sirve /pagos/ir).
        $metadata = array_merge($payment->metadata ?? [], $checkout['meta'] ?? [], isset($checkout['form']) ? ['redirect_form' => $checkout['form']] : []);
        $model->update($payment->id, ['provider_reference' => $checkout['provider_reference'], 'metadata' => $metadata]);
        service('audit')->log('payment_started', 'payment', $payment->id, [], ['amount' => $amount, 'purpose' => $purpose, 'provider' => $gateway->name()], [], $user->id);

        $url = isset($checkout['form']) ? site_url('pagos/ir/' . $payment->transaction_id) : $checkout['redirect_url'];

        return ['ok' => true, 'payment' => $model->find($payment->id), 'url' => $url];
    }

    /**
     * Pasarela para una compra NUEVA: la elegida por el cliente (debe estar disponible) o, si no eligio, la primera
     * disponible que sirva (con renovacion automatica, la primera que la soporte).
     *
     * @throws GatewayNotConfiguredException
     */
    private function checkoutGateway(?string $provider, bool $needsRecurring): PaymentGatewayInterface
    {
        $factory   = $this->factory ?? new GatewayFactory();
        $available = $factory->available();
        $supports  = static fn (PaymentGatewayInterface $g): bool => ! $needsRecurring || ($g instanceof RecurringGatewayInterface && $g->supportsRecurring());

        if ($provider === null || $provider === '') {
            foreach ($available as $code) {
                $gateway = $factory->make($code);
                if ($supports($gateway)) {
                    return $gateway;
                }
            }

            throw new GatewayNotConfiguredException($available === []
                ? 'Los pagos no están disponibles en este momento.'
                : 'La renovación automática no está disponible con las pasarelas de pago actuales.');
        }

        if (! in_array($provider, $available, true)) {
            throw new GatewayNotConfiguredException('Ese medio de pago no está disponible.');
        }

        $gateway = $factory->make($provider);
        if (! $supports($gateway)) {
            throw new GatewayNotConfiguredException('Ese medio de pago no admite renovación automática.');
        }

        return $gateway;
    }

    /**
     * Resultado de un pago cuando el cliente VUELVE del proveedor (Webpay, Flow, Mercado Pago). Lo que trae el navegador
     * no se cree: el adaptador consulta o confirma con el proveedor y esto solo liquida lo que el proveedor afirma. Es
     * seguro llamarlo varias veces (recargas, webhook y retorno a la vez): settle() es idempotente.
     *
     * @param array<string, mixed> $params parametros del retorno (GET + POST)
     */
    public function handleReturn(string $transactionId, array $params): ?Payment
    {
        $payment = $this->find($transactionId);
        if ($payment === null || $payment->isFinal()) {
            return $payment;
        }

        try {
            $gateway = $this->gateway($payment->provider);
        } catch (GatewayNotConfiguredException) {
            return $payment;
        }

        if (! $gateway instanceof BrowserReturnInterface) {
            return $payment;   // el resultado llega por webhook (o por el sandbox)
        }

        try {
            $data = $gateway->handleReturn($payment, $params);
        } catch (Throwable $e) {
            // No se pudo confirmar con el proveedor: el pago sigue pendiente y se puede volver a revisar.
            log_message('error', "Retorno de {$payment->provider} para {$transactionId}: " . $e->getMessage());

            return $payment;
        }

        if ($data['status'] === 'pending') {
            return $payment;
        }

        $meta = array_filter(['notified_amount' => $data['amount'] ?? null, 'method' => $data['method'] ?? null, 'failure' => $data['failure_reason'] ?? null], static fn ($v): bool => $v !== null);

        return $this->settle($payment->transaction_id, $data['status'], $data['provider_reference'], $meta + ($data['meta'] ?? []));
    }

    /** Crea el documento tributario pendiente. Un fallo aquí nunca debe afectar el pago ya acreditado. */
    private function requestTaxDocument(Payment $payment): void
    {
        try {
            service('taxDocuments')->requestForPayment($payment);
        } catch (Throwable $e) {
            log_message('error', 'No se pudo crear el documento tributario del pago ' . $payment->transaction_id . ': ' . $e->getMessage());
        }
    }

    private function fulfill(Payment $payment): void
    {
        $meta = $payment->metadata ?? [];

        if ($payment->purpose === 'subscription' && $payment->plan_id !== null) {
            // Cobro automático: se EXTIENDE la suscripción existente (no se crea otra).
            if (! empty($meta['renewal_of'])) {
                $existing = model(\App\Models\SubscriptionModel::class)->find((int) $meta['renewal_of']);
                if ($existing !== null && $existing->user_id === $payment->user_id) {
                    service('plans')->extend($existing);
                    model(PaymentModel::class)->update($payment->id, ['subscription_id' => $existing->id]);
                }

                return;
            }

            $plan = service('plans')->find($payment->plan_id);
            if ($plan !== null) {
                $sub = service('plans')->activate(
                    $payment->user_id, $plan, (string) ($meta['cycle'] ?? 'monthly'),
                    $payment->provider, $payment->provider_reference, (int) $payment->amount,
                );
                model(PaymentModel::class)->update($payment->id, ['subscription_id' => $sub->id]);

                if (! empty($meta['auto_renew']) && ! empty($meta['payment_method_id'])) {
                    service('plans')->enableAutoRenew($sub->id, (int) $meta['payment_method_id']);
                }
            }

            return;
        }

        // Registro de un medio de pago nuevo para una suscripción que ya existe.
        if ($payment->purpose === 'other' && ! empty($meta['card_update']) && ! empty($meta['payment_method_id']) && ! empty($meta['subscription_id'])) {
            $sub = model(\App\Models\SubscriptionModel::class)->find((int) $meta['subscription_id']);
            if ($sub !== null && $sub->user_id === $payment->user_id) {
                service('plans')->enableAutoRenew($sub->id, (int) $meta['payment_method_id']);
            }

            return;
        }

        if ($payment->purpose === 'credits') {
            $credits = (int) ($payment->metadata['credits'] ?? 0);
            if ($credits > 0) {
                service('credits')->grant($payment->user_id, $credits, 'purchase', $payment->metadata['description'] ?? 'Compra de créditos', 'payment', $payment->id, $payment->id);
            }
            service('analytics')->track('purchase', ['user_id' => $payment->user_id, 'value' => $payment->amount, 'meta' => ['type' => 'credits']]);
        }
    }
}
