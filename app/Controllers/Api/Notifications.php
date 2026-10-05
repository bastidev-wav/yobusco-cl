<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

class Notifications extends BaseController
{
    public function count(): ResponseInterface
    {
        $user = $this->requireUser();

        return $this->json(['ok' => true, 'count' => service('notifications')->unreadCount($user->id), 'chat' => service('chat')->unreadTotal($user->id)]);
    }
}
