<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Mi moderación: contenido rechazado u oculto y sistema de apelación.
 */
class Moderation extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Moderación y apelaciones', 'noindex' => true]);

        return view('account/moderation', service('moderation')->userModerationOverview($user->id) + ['reasons' => []]);
    }

    public function appeal(): RedirectResponse
    {
        $user   = $this->requireUser();
        $result = service('moderation')->submitAppeal($user->id, (string) $this->request->getPost('item_type'), (int) $this->request->getPost('item_id'), (string) $this->request->getPost('message'));

        return $result['ok']
            ? $this->backWith('success', 'Recibimos tu apelación. Un moderador la revisará y te responderemos.', site_url('cuenta/moderacion'))
            : $this->backWith('error', $result['error'] ?? 'No pudimos enviar la apelación.', site_url('cuenta/moderacion'));
    }
}
