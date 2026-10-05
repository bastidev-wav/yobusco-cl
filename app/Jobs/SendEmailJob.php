<?php

declare(strict_types=1);

namespace App\Jobs;

/**
 * Envía un correo transaccional (plantilla + datos serializables).
 */
class SendEmailJob implements JobInterface
{
    public function handle(array $payload): void
    {
        service('mail')->deliver([
            'to'       => (string) $payload['to'],
            'subject'  => (string) $payload['subject'],
            'template' => (string) $payload['template'],
            'data'     => (array) ($payload['data'] ?? []),
        ]);
    }
}