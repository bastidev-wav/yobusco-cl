<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;
use Config\OAuth;

/**
 * Inicio y cierre de sesión. Protegido contra fuerza bruta (bloqueo por identificador e IP),
 * regenera la sesión al autenticar y valida la URL de retorno (sin open redirect).
 */
class Login extends BaseController
{
    public function form(): string
    {
        $oauth = config(OAuth::class);

        return view('auth/login', [
            'back' => (string) $this->request->getGet('volver'),
            'google' => $oauth->googleEnabled(), 'facebook' => $oauth->facebookEnabled(),
        ]);
    }

    public function attempt(): RedirectResponse
    {
        [$data, $errors] = $this->validateInput([
            'email'    => 'required|valid_email|max_length[190]',
            'password' => 'required|max_length[200]',
        ], [
            'email'    => ['required' => 'Ingresa tu correo.', 'valid_email' => 'Ingresa un correo válido.'],
            'password' => ['required' => 'Ingresa tu contraseña.'],
        ]);

        $back = (string) $this->request->getPost('volver');

        if ($errors !== []) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        $result = service('auth')->attempt((string) $data['email'], (string) $data['password'], (bool) $this->request->getPost('remember'));

        if (! $result['ok'] && $result['error'] === 'mfa_required') {
            session()->set('mfa_back', $back);

            return redirect()->to(site_url('ingresar/verificacion'));
        }

        if (! $result['ok']) {
            $message = match ($result['error']) {
                'locked'    => 'Demasiados intentos fallidos. Intenta nuevamente en ' . max((int) ceil($result['retryAfter'] / 60), 1) . ' minuto(s).',
                'suspended' => 'Tu cuenta está suspendida. Revisa nuestras políticas de moderación o contáctanos.',
                'banned'    => 'Esta cuenta no puede iniciar sesión.',
                default     => 'El correo o la contraseña no son correctos.',
            };

            return redirect()->back()->withInput()->with('error', $message);
        }

        $user = $result['user'];
        $default = $user->status === 'pending_deletion' ? site_url('cuenta/privacidad') : site_url('cuenta');

        if ($user->status === 'pending_deletion') {
            session()->setFlashdata('warning', 'Tu cuenta tiene una eliminación programada. Puedes cancelarla desde Privacidad.');
        }

        return redirect()->to($this->safeReturnUrl($back, $default));
    }

    public function logout(): RedirectResponse
    {
        service('auth')->logout();

        return redirect()->to(site_url())->with('success', 'Cerraste sesión. ¡Hasta pronto!');
    }
}
