<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Privacidad: qué se publica, exportación de datos, eliminación de cuenta y consentimientos.
 */
class Privacy extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Privacidad', 'noindex' => true]);

        $consents = db_connect()->table('user_consents')->where('user_id', $user->id)->orderBy('id', 'DESC')->limit(15)->get()->getResultArray();

        return view('account/privacy', ['user' => $user, 'profile' => service('users')->profile($user->id), 'public' => service('users')->publicProfile($user->id), 'consents' => $consents]);
    }

    public function update(): RedirectResponse
    {
        $user = $this->requireUser();
        service('users')->updatePrivacy($user, $this->request->getPost() ?: []);

        return $this->backWith('success', 'Actualizamos lo que se muestra en tu perfil público.', site_url('cuenta/privacidad'));
    }

    /** Descarga de todos tus datos (derecho de acceso y portabilidad). */
    public function export(): ResponseInterface
    {
        $user = $this->requireUser();
        $data = service('users')->exportData($user);

        return $this->response->setHeader('Content-Disposition', 'attachment; filename="mis-datos-yobusco-' . date('Ymd') . '.json"')
            ->setHeader('Cache-Control', 'no-store')->setContentType('application/json; charset=UTF-8')
            ->setBody((string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public function delete(): RedirectResponse
    {
        $user = $this->requireUser();

        if ($this->request->getPost('confirm') !== 'ELIMINAR') {
            return $this->backWith('error', 'Escribe ELIMINAR para confirmar.', site_url('cuenta/privacidad'));
        }

        $result = service('users')->requestDeletion($user, (string) $this->request->getPost('password'));

        return $result['ok']
            ? $this->backWith('success', 'Programamos la eliminación de tu cuenta. Tienes 15 días para cancelarla.', site_url('cuenta/privacidad'))
            : $this->backWith('error', $result['error'] ?? 'No pudimos programar la eliminación.', site_url('cuenta/privacidad'));
    }

    public function cancelDeletion(): RedirectResponse
    {
        service('users')->cancelDeletion($this->requireUser());

        return $this->backWith('success', 'Cancelamos la eliminación de tu cuenta. ¡Qué bueno que te quedas!', site_url('cuenta'));
    }
}
