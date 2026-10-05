<?php

declare(strict_types=1);

namespace App\Jobs;

/**
 * Crea una notificación interna (y su correo, si corresponde) de forma asíncrona.
 */
class SendNotificationJob implements JobInterface
{
    public function handle(array $payload): void
    {
        service('notifications')->notify(
            (int) $payload['user_id'],
            (string) $payload['type'],
            (array) $payload['payload'],
            (bool) ($payload['allow_email'] ?? true),
        );
    }
}