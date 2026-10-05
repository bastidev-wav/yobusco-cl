<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Segundo paso del inicio de sesión: código de la app autenticadora o código de recuperación.
 * La sesión real solo se crea cuando el código es correcto (ver AuthService::completeMfa).
 */
class Mfa extends BaseController
{
    public function form(): string|RedirectResponse
    {
        if (service('auth')->pendingMfa() === null) {
            return redirect()->to(site_url('ingresar'))->with('info', 'Tu ingreso venció. Inicia sesión de nuevo.');
        }

        return view('auth/mfa');
    }

    public function verify(): RedirectResponse
    {
        $auth   = service('auth');
        $result = $auth->completeMfa((string) $this->request->getPost('code'));

        if (! $result['ok']) {
            if ($result['error'] === 'expired') {
                return redirect()->to(site_url('ingresar'))->with('info', 'Tu ingreso venció. Inicia sesión de nuevo.');
            }

            if ($result['error'] === 'locked') {
                $auth->cancelMfa();

                return redirect()->to(site_url('ingresar'))->with('error', 'Demasiados intentos con códigos incorrectos. Intenta de nuevo en unos minutos.');
            }

            return redirect()->back()->with('error', 'El código no es correcto. Revisa tu app autenticadora o usa un código de recuperación.');
        }

        $back = (string) session()->get('mfa_back');
        session()->remove('mfa_back');

        $user = $result['user'];

        return redirect()->to($this->safeReturnUrl($back, site_url($user->status === 'pending_deletion' ? 'cuenta/privacidad' : 'cuenta')));
    }

    public function cancel(): RedirectResponse
    {
        service('auth')->cancelMfa();
        session()->remove('mfa_back');

        return redirect()->to(site_url('ingresar'));
    }
}
