<?php

declare(strict_types=1);

namespace App\Jobs;

/**
 * Entrega un webhook saliente. Si el destino no responde 2xx lanza una excepción y la cola lo reintenta.
 */
class DeliverWebhookJob implements JobInterface
{
    public function handle(array $payload): void
    {
        $id = (int) ($payload['delivery_id'] ?? 0);
        if ($id > 0) {
            service('webhooks')->deliver($id);
        }
    }
}
