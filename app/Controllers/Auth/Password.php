<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Recuperación de contraseña por correo. La solicitud responde siempre igual (no revela si
 * el correo existe); el enlace vence y es de un solo uso; al restablecer se invalidan sesiones.
 */
class Password extends BaseController
{
    public function forgotForm(): string
    {
        return view('auth/forgot');
    }

    public function forgot(): RedirectResponse
    {
        [$data, $errors] = $this->validateInput(['email' => 'required|valid_email|max_length[190]'], ['email' => ['required' => 'Ingresa tu correo.', 'valid_email' => 'Ingresa un correo válido.']]);

        if ($errors !== []) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        service('users')->requestPasswordReset((string) $data['email']);

        return redirect()->to(site_url('ingresar'))->with('success', 'Si el correo está registrado, te enviamos un enlace para restablecer tu contraseña. Revisa tu bandeja de entrada.');
    }

    public function resetForm(string $token): string
    {
        $valid = service('verification')->findPasswordReset($token) !== null;

        return view('auth/reset', ['token' => $token, 'valid' => $valid]);
    }

    public function reset(string $token): RedirectResponse
    {
        [$data, $errors] = $this->validateInput([
            'password' => 'required|max_length[128]', 'password_repeat' => 'required|matches[password]',
        ], ['password' => ['required' => 'Crea una contraseña.'], 'password_repeat' => ['required' => 'Repite tu contraseña.', 'matches' => 'Las contraseñas no coinciden.']]);

        if ($errors !== []) {
            return redirect()->back()->with('errors', $errors);
        }

        $result = service('users')->resetPassword($token, (string) $data['password']);

        if (! $result['ok']) {
            return redirect()->back()->with('errors', ['password' => $result['error']]);
        }

        return redirect()->to(site_url('ingresar'))->with('success', 'Tu contraseña fue actualizada. Ya puedes iniciar sesión.');
    }
}
