<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use App\Libraries\Rut;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Seguridad: cambio de contraseña, cambio de correo (con verificación) y RUT (cifrado, privado).
 */
class Security extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Seguridad', 'noindex' => true]);

        $rut = service('rutVault')->decrypt($user->rut_enc);

        return view('account/security', [
            'user' => $user, 'rutMasked' => $rut ? Rut::mask($rut) : null,
            'remembered' => db_connect()->table('remember_tokens')->where('user_id', $user->id)->where('expires_at >', now_db())->countAllResults(),
            'mfaEnabled' => service('mfa')->isEnabled($user->id), 'mfaRequired' => service('mfa')->requiredFor($user),
            'hasPassword' => $user->hasPassword(), 'logins' => db_connect()->table('audit_logs')->select('action, ip, created_at')->where('actor_id', $user->id)->whereIn('action', ['login', 'login_locked', 'password_changed'])->orderBy('id', 'DESC')->limit(8)->get()->getResultArray(),
        ]);
    }

    public function password(): RedirectResponse
    {
        $user = $this->requireUser();
        [$data, $errors] = $this->validateInput(['current_password' => 'required', 'new_password' => 'required|max_length[128]', 'new_password_repeat' => 'required|matches[new_password]'],
            ['current_password' => ['required' => 'Ingresa tu contraseña actual.'], 'new_password' => ['required' => 'Ingresa la nueva contraseña.'], 'new_password_repeat' => ['required' => 'Repite la nueva contraseña.', 'matches' => 'Las contraseñas no coinciden.']]);

        if ($errors !== []) {
            return redirect()->back()->with('errors', $errors);
        }

        $result = service('users')->changePassword($user, (string) $data['current_password'], (string) $data['new_password']);

        return $result['ok']
            ? $this->backWith('success', 'Contraseña actualizada. Cerramos tus sesiones en otros dispositivos.', site_url('cuenta/seguridad'))
            : redirect()->back()->with('errors', ['current_password' => $result['error']]);
    }

    public function email(): RedirectResponse
    {
        $user = $this->requireUser();
        [$data, $errors] = $this->validateInput(['new_email' => 'required|valid_email|max_length[190]', 'password' => 'required'], ['new_email' => ['required' => 'Ingresa el nuevo correo.', 'valid_email' => 'Ingresa un correo válido.'], 'password' => ['required' => 'Confirma con tu contraseña.']]);

        if ($errors !== []) {
            return redirect()->back()->with('errors', $errors);
        }

        $result = service('users')->requestEmailChange($user, (string) $data['new_email'], (string) $data['password']);

        return $result['ok']
            ? $this->backWith('success', 'Te enviamos un enlace al nuevo correo. El cambio se aplica al confirmarlo.', site_url('cuenta/seguridad'))
            : redirect()->back()->with('errors', ['new_email' => $result['error']]);
    }

    public function rut(): RedirectResponse
    {
        $user = $this->requireUser();
        $rut  = trim((string) $this->request->getPost('rut'));

        if ($rut === '') {
            return redirect()->back()->with('errors', ['rut' => 'Ingresa tu RUT.']);
        }

        $result = service('users')->setRut($user, $rut);

        return $result['ok']
            ? $this->backWith('success', 'Guardamos tu RUT de forma cifrada. Nunca se muestra públicamente.', site_url('cuenta/seguridad'))
            : redirect()->back()->with('errors', ['rut' => $result['error']]);
    }
    // ------------------------------------------------------------------
    // Verificación en dos pasos
    // ------------------------------------------------------------------

    public function mfa(): string
    {
        $user = $this->requireUser();
        $mfa  = service('mfa');
        service('seo')->set(['title' => 'Verificación en dos pasos', 'noindex' => true]);

        $enabled = $mfa->isEnabled($user->id);

        return view('account/mfa', [
            'user' => $user, 'enabled' => $enabled, 'required' => $mfa->requiredFor($user), 'hasPassword' => $user->hasPassword(),
            'setup' => $enabled ? null : $mfa->beginSetup($user), 'codesLeft' => $enabled ? $mfa->recoveryCodesLeft($user->id) : 0,
            'recovery' => (array) session()->getFlashdata('mfa_recovery'),
        ]);
    }

    public function mfaEnable(): RedirectResponse
    {
        $user   = $this->requireUser();
        $result = service('mfa')->confirmSetup($user, (string) $this->request->getPost('code'));

        if (! $result['ok']) {
            return redirect()->to(site_url('cuenta/seguridad/2fa'))->with('errors', ['code' => $result['error']]);
        }

        session()->setFlashdata('mfa_recovery', $result['recovery']);

        return $this->backWith('success', 'Verificación en dos pasos activada. Guarda tus códigos de recuperación.', site_url('cuenta/seguridad/2fa'));
    }

    public function mfaDisable(): RedirectResponse
    {
        $user   = $this->requireUser();
        $result = service('mfa')->disable($user, (string) $this->request->getPost('password'), (string) $this->request->getPost('code'));

        return $result['ok']
            ? $this->backWith('success', 'Desactivamos la verificación en dos pasos.', site_url('cuenta/seguridad'))
            : redirect()->to(site_url('cuenta/seguridad/2fa'))->with('errors', ['disable' => $result['error']]);
    }

    public function mfaCodes(): RedirectResponse
    {
        $user   = $this->requireUser();
        $result = service('mfa')->regenerateRecoveryCodes($user, (string) $this->request->getPost('password'), (string) $this->request->getPost('code'));

        if (! $result['ok']) {
            return redirect()->to(site_url('cuenta/seguridad/2fa'))->with('errors', ['codes' => $result['error']]);
        }

        session()->setFlashdata('mfa_recovery', $result['recovery']);

        return $this->backWith('success', 'Generamos códigos de recuperación nuevos. Los anteriores ya no sirven.', site_url('cuenta/seguridad/2fa'));
    }
}
