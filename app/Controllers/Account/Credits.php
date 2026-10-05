<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use App\Controllers\Concerns\ChoosesPaymentProvider;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Créditos: saldo, compra de paquetes, códigos promocionales e historial.
 */
class Credits extends BaseController
{
    use ChoosesPaymentProvider;

    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Créditos', 'noindex' => true]);

        return view('account/credits', [
            'balance' => service('credits')->balance($user->id), 'packages' => service('credits')->packages(), 'history' => service('credits')->history($user->id, 40),
            'costs' => service('promotions')->costsPerDay(), 'discount' => service('featureGate')->promotionDiscountPercent($user->id), 'paymentsAvailable' => service('payments')->isAvailable(),
        ]);
    }

    public function buy(int $packageId): RedirectResponse|string
    {
        $user    = $this->requireUser();
        $package = model(\App\Models\CreditPackageModel::class)->find($packageId);

        if ($package === null) {
            return $this->backWith('error', 'El paquete no existe.', site_url('cuenta/creditos'));
        }

        $pick = $this->pickProvider(false, [
            'title' => 'Paquete de créditos ' . $package['name'], 'summary' => money((int) $package['price_clp']),
            'action' => site_url('cuenta/creditos/comprar/' . $packageId), 'hidden' => [], 'backUrl' => site_url('cuenta/creditos'),
        ]);
        if (isset($pick['error'])) {
            return $this->backWith('error', $pick['error'], site_url('cuenta/creditos'));
        }
        if (isset($pick['view'])) {
            return $pick['view'];
        }

        $result = service('payments')->startCreditsCheckout($user, $package, $pick['provider']);

        return $result['ok'] ? redirect()->to($result['url']) : $this->backWith('error', $result['error'] ?? 'No pudimos iniciar el pago.', site_url('cuenta/creditos'));
    }

    public function promo(): RedirectResponse
    {
        $user   = $this->requireUser();
        $result = service('credits')->redeemPromo($user->id, (string) $this->request->getPost('code'));

        return $result['ok']
            ? $this->backWith('success', '¡Código canjeado! Sumaste ' . $result['credits'] . ' créditos.', site_url('cuenta/creditos'))
            : $this->backWith('error', $result['error'] ?? 'No pudimos canjear el código.', site_url('cuenta/creditos'));
    }
}
