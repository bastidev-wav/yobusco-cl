<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Verificación de correo por enlace (y reenvío).
 */
class Verification extends BaseController
{
    public function email(string $token): RedirectResponse
    {
        $user = service('verification')->verifyEmailToken($token);

        if ($user === null) {
            return redirect()->to($this->user ? site_url('cuenta/verificacion') : site_url('ingresar'))
                ->with('error', 'El enlace de verificación no es válido o ya venció. Solicita uno nuevo desde tu cuenta.');
        }

        service('auth')->refresh();

        return redirect()->to($this->user ? site_url('cuenta') : site_url('ingresar'))->with('success', '¡Correo verificado! Ya puedes publicar.');
    }

    public function resendEmail(): RedirectResponse
    {
        $user = $this->requireUser();

        if ($user->isEmailVerified()) {
            return $this->backWith('info', 'Tu correo ya está verificado.', site_url('cuenta'));
        }

        $sent = service('verification')->sendEmailVerification($user);

        return $sent
            ? $this->backWith('success', 'Te enviamos un nuevo enlace de verificación.', site_url('cuenta/verificacion'))
            : $this->backWith('warning', 'Solicitaste demasiados correos. Intenta nuevamente en una hora.', site_url('cuenta/verificacion'));
    }
}
