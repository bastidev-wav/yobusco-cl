<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Concerns\ChoosesPaymentProvider;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Página pública de planes (comparación completa) e inicio de suscripción.
 */
class Plans extends BaseController
{
    use ChoosesPaymentProvider;

    public function index(): string
    {
        $plans      = service('plans');
        $comparison = $plans->comparison();
        $cycle      = $this->request->getGet('ciclo') === 'anual' ? 'yearly' : 'monthly';
        $cards      = [];

        foreach ($comparison['plans'] as $plan) {
            $cards[] = ['plan' => $plan, 'features' => $plans->features($plan->id)];
        }

        service('seo')->set(['title' => 'Planes y precios', 'description' => 'Empieza gratis y crece cuando quieras: planes Plus, PRO, Empresa y Business+ con más publicaciones, visibilidad y herramientas.', 'canonical' => site_url('planes')]);

        return view('plans/index', [
            'cards' => $cards, 'comparison' => $comparison, 'cycle' => $cycle,
            'current' => $this->user ? $plans->planFor($this->user->id)->code : null,
            'packages' => service('credits')->packages(), 'paymentsAvailable' => service('payments')->isAvailable(),
            'recurring' => service('payments')->isRecurringAvailable(),
        ]);
    }

    public function subscribe(string $code): RedirectResponse|string
    {
        $user = $this->requireUser();
        $plan = service('plans')->find($code);

        if ($plan === null || ! $plan->is_active) {
            return $this->backWith('error', 'El plan seleccionado no existe.', site_url('planes'));
        }

        $cycle     = $this->request->getPost('cycle') === 'yearly' && $plan->price_yearly !== null ? 'yearly' : 'monthly';
        $autoRenew = $this->request->getPost('auto_renew') === '1';

        // Con varias pasarelas disponibles se pregunta cuál usar; con una sola se va directo.
        $pick = $this->pickProvider($autoRenew, [
            'title' => 'Plan ' . $plan->name . ' (' . ($cycle === 'yearly' ? 'anual' : 'mensual') . ')', 'summary' => money($cycle === 'yearly' ? (int) $plan->price_yearly : $plan->price_monthly),
            'action' => site_url('planes/' . $plan->code . '/suscribir'), 'hidden' => ['cycle' => $cycle] + ($autoRenew ? ['auto_renew' => '1'] : []), 'backUrl' => site_url('planes'),
        ]);
        if (isset($pick['error'])) {
            return $this->backWith('error', $pick['error'], site_url('planes'));
        }
        if (isset($pick['view'])) {
            return $pick['view'];
        }

        $result = service('payments')->startPlanCheckout($user, $plan, $cycle, $autoRenew, $pick['provider']);

        if (! $result['ok']) {
            return $this->backWith('error', $result['error'] ?? 'No pudimos iniciar el pago.', site_url('planes'));
        }

        return redirect()->to($result['url']);
    }
}
