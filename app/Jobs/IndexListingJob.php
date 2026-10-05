<?php

declare(strict_types=1);

namespace App\Jobs;

/**
 * Mantiene sincronizado el índice de búsqueda con la publicación.
 */
class IndexListingJob implements JobInterface
{
    public function handle(array $payload): void
    {
        $id = (int) ($payload['listing_id'] ?? 0);
        if ($id <= 0) {
            return;
        }

        $engine = service('search')->engine();
        ! empty($payload['remove']) ? $engine->remove($id) : $engine->index($id);
    }
}