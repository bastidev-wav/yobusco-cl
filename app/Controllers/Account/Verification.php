<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Verificaciones: correo, teléfono (código SMS) e identidad (documento revisado manualmente).
 */
class Verification extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Verificaciones', 'noindex' => true]);

        $pending = db_connect()->table('user_verifications')->whereIn('type', ['identity', 'business'])->where('user_id', $user->id)->orderBy('id', 'DESC')->limit(5)->get()->getResultArray();

        return view('account/verification', ['user' => $user, 'pending' => $pending, 'phoneCode' => (bool) session()->get('phone_code_sent')]);
    }

    public function sendPhone(): RedirectResponse
    {
        $user   = $this->requireUser();
        $result = service('verification')->sendPhoneCode($user, (string) ($this->request->getPost('phone') ?: $user->phone));

        if (! $result['ok']) {
            return $this->backWith('error', $result['error'] ?? 'No pudimos enviar el código.', site_url('cuenta/verificacion'));
        }

        session()->set('phone_code_sent', true);
        $note = config('Platform')->smsDriver === 'log' ? ' (Modo desarrollo: el SMS no se envía; el código queda en writable/logs.)' : '';

        return $this->backWith('success', 'Te enviamos un código por SMS.' . $note, site_url('cuenta/verificacion'));
    }

    public function confirmPhone(): RedirectResponse
    {
        $user   = $this->requireUser();
        $result = service('verification')->verifyPhoneCode($user, (string) $this->request->getPost('code'));

        if (! $result['ok']) {
            return $this->backWith('error', $result['error'] ?? 'El código no es correcto.', site_url('cuenta/verificacion'));
        }

        session()->remove('phone_code_sent');

        return $this->backWith('success', '¡Teléfono verificado!', site_url('cuenta/verificacion'));
    }

    public function document(): RedirectResponse
    {
        $user = $this->requireUser();
        $type = $this->request->getPost('type') === 'business' ? 'business' : 'identity';

        if ($type === 'identity' && ! $user->hasRut()) {
            return $this->backWith('warning', 'Primero agrega tu RUT en Seguridad: la verificación de identidad lo requiere.', site_url('cuenta/verificacion'));
        }

        $file = $this->request->getFile('document');
        if ($file === null || ! $file->isValid()) {
            return $this->backWith('error', 'Adjunta una foto clara de tu documento.', site_url('cuenta/verificacion'));
        }

        $upload = service('images')->upload($file, $user->id, 'verification');
        if (! $upload['ok']) {
            return $this->backWith('error', $upload['error'] ?? 'No pudimos subir el documento.', site_url('cuenta/verificacion'));
        }

        service('verification')->requestManualVerification($user, $type, $upload['asset']->id, mb_substr(trim(strip_tags((string) $this->request->getPost('notes'))), 0, 500));

        return $this->backWith('success', 'Recibimos tu solicitud. La revisaremos pronto; el documento solo lo ve el personal autorizado.', site_url('cuenta/verificacion'));
    }
}
