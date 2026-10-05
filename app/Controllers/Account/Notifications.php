<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

class Notifications extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Notificaciones', 'noindex' => true]);

        $page  = max((int) $this->request->getGet('page'), 1);
        $total = model(\App\Models\NotificationModel::class)->where('user_id', $user->id)->countAllResults();

        return view('account/notifications', [
            'items' => service('notifications')->latest($user->id, 30, ($page - 1) * 30), 'unread' => service('notifications')->unreadCount($user->id),
            'page' => $page, 'pages' => (int) ceil($total / 30),
        ]);
    }

    public function read(): RedirectResponse
    {
        $user = $this->requireUser();
        $id   = (int) $this->request->getPost('id');
        service('notifications')->markRead($user->id, $id > 0 ? $id : null);

        return $this->backWith('success', $id > 0 ? 'Notificación marcada como leída.' : 'Marcaste todas como leídas.', site_url('cuenta/notificaciones'));
    }
}
