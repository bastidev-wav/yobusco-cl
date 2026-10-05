<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use App\Controllers\Concerns\ChoosesPaymentProvider;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Features;

/**
 * Plan actual, uso de cupos, historial de pagos y cancelación.
 */
class Plan extends BaseController
{
    use ChoosesPaymentProvider;

    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Plan y suscripción', 'noindex' => true]);

        $plans    = service('plans');
        $features = $plans->featuresForUser($user->id);
        $gate     = service('featureGate');

        return view('account/plan', [
            'plan' => $plans->planFor($user->id), 'subscription' => $plans->activeSubscription($user->id), 'features' => $features, 'definitions' => config(Features::class)->definitions,
            'usage' => [
                'listings' => $gate->activeListingsCount($user->id), 'quotes' => $gate->canSendQuote($user->id)->used,
                'featured' => $gate->canFeatureListing($user->id)->used,
            ],
            'payments' => service('payments')->history($user->id, 20), 'allPlans' => $plans->all(),
            'recurring' => service('payments')->isRecurringAvailable(), 'methods' => service('paymentMethods')->forUser($user->id),
        ]);
    }

    /** Registrar o cambiar la tarjeta de la renovación automática (el proveedor la guarda; aquí nunca se ve). */
    public function cardUpdate(): RedirectResponse|string
    {
        $user = $this->requireUser();
        $sub  = service('plans')->activeSubscription($user->id);

        if ($sub === null) {
            return $this->backWith('warning', 'No tienes una suscripción activa.', site_url('cuenta/plan'));
        }

        $pick = $this->pickProvider(true, [
            'title' => 'Registrar la tarjeta de tu renovación automática', 'summary' => '', 'action' => site_url('cuenta/plan/renovacion/tarjeta'), 'hidden' => [], 'backUrl' => site_url('cuenta/plan'),
        ]);
        if (isset($pick['error'])) {
            return $this->backWith('error', $pick['error'], site_url('cuenta/plan'));
        }
        if (isset($pick['view'])) {
            return $pick['view'];
        }

        $result = service('payments')->startCardUpdate($user, $sub, $pick['provider']);

        return $result['ok'] ? redirect()->to($result['url']) : $this->backWith('error', $result['error'] ?? 'No pudimos iniciar el registro de la tarjeta.', site_url('cuenta/plan'));
    }

    public function disableAutoRenew(): RedirectResponse
    {
        $user = $this->requireUser();

        return service('plans')->disableAutoRenew($user->id)
            ? $this->backWith('success', 'Desactivamos la renovación automática. Conservas tus beneficios hasta el final del período pagado.', site_url('cuenta/plan'))
            : $this->backWith('warning', 'Tu plan no tenía renovación automática.', site_url('cuenta/plan'));
    }

    /** Cobra ahora el intento pendiente (por ejemplo, tras recargar la tarjeta). Solo del propio cliente. */
    public function retryNow(): RedirectResponse
    {
        $user = $this->requireUser();
        $sub  = service('plans')->activeSubscription($user->id);

        if ($sub === null || ! $sub->auto_renew || $sub->status !== 'past_due') {
            return $this->backWith('warning', 'No hay un cobro pendiente para reintentar.', site_url('cuenta/plan'));
        }

        $outcome = service('billing')->retryNow($sub->id);

        return match ($outcome) {
            'paid'   => $this->backWith('success', '¡Listo! Cobramos tu renovación y tu plan sigue activo.', site_url('cuenta/plan')),
            'failed' => $this->backWith('error', 'El cobro fue rechazado de nuevo. Revisa tu tarjeta o registra otra.', site_url('cuenta/plan')),
            default  => $this->backWith('warning', 'No pudimos procesar el cobro ahora. Lo intentaremos de nuevo más tarde.', site_url('cuenta/plan')),
        };
    }

    public function removeCard(int $methodId): RedirectResponse
    {
        $user = $this->requireUser();

        return service('paymentMethods')->remove($user->id, $methodId)
            ? $this->backWith('success', 'Quitamos la tarjeta. Tu renovación automática quedó desactivada.', site_url('cuenta/plan'))
            : $this->backWith('error', 'No encontramos esa tarjeta.', site_url('cuenta/plan'));
    }

    public function cancel(): RedirectResponse
    {
        $user = $this->requireUser();

        return service('plans')->cancel($user->id, true)
            ? $this->backWith('success', 'Tu suscripción no se renovará. Conservas tus beneficios hasta el final del período pagado.', site_url('cuenta/plan'))
            : $this->backWith('warning', 'No tienes una suscripción activa para cancelar.', site_url('cuenta/plan'));
    }
}
