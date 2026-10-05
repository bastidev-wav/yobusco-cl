<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\RedirectResponse;

/**
 * Página pública de planes (comparación completa) e inicio de suscripción.
 */
class Plans extends BaseController
{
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

    public function subscribe(string $code): RedirectResponse
    {
        $user = $this->requireUser();
        $plan = service('plans')->find($code);

        if ($plan === null || ! $plan->is_active) {
            return $this->backWith('error', 'El plan seleccionado no existe.', site_url('planes'));
        }

        $cycle  = $this->request->getPost('cycle') === 'yearly' ? 'yearly' : 'monthly';
        $result = service('payments')->startPlanCheckout($user, $plan, $cycle, $this->request->getPost('auto_renew') === '1');

        if (! $result['ok']) {
            return $this->backWith('error', $result['error'] ?? 'No pudimos iniciar el pago.', site_url('planes'));
        }

        return redirect()->to($result['url']);
    }
}
