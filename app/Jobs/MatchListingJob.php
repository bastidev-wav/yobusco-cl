<?php

declare(strict_types=1);

namespace App\Jobs;

/**
 * Calcula coincidencias Solicitud ↔ Oferta tras publicarse una publicación y notifica.
 */
class MatchListingJob implements JobInterface
{
    public function handle(array $payload): void
    {
        $listing = service('listings')->find((int) ($payload['listing_id'] ?? 0));
        if ($listing === null || ! $listing->isPublished()) {
            return;
        }

        service('matching')->notifyForListing($listing);
    }
}