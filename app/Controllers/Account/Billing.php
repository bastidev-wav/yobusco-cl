<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Facturación del cliente: elegir boleta o factura, datos del receptor y descarga de sus documentos tributarios.
 */
class Billing extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Facturación', 'noindex' => true]);

        $taxes = service('taxDocuments');

        return view('account/billing', [
            'profile'   => $taxes->profile($user->id) ?? [],
            'documents' => $taxes->forUser($user->id),
            'enabled'   => $taxes->enabled(),
            'regions'   => service('geo')->regions(),
            'communes'  => array_values(service('geo')->communes()),
        ]);
    }

    public function save(): RedirectResponse
    {
        $user   = $this->requireUser();
        $result = service('taxDocuments')->saveProfile($user->id, (array) $this->request->getPost());

        if (! $result['ok']) {
            return redirect()->back()->withInput()->with('errors', $result['errors']);
        }

        return $this->backWith('success', 'Guardamos tus datos de facturación. Se usarán en tus próximos pagos.', site_url('cuenta/facturacion'));
    }
}
