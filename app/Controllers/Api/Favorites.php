<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Alterna favoritos. Solo se pueden guardar publicaciones visibles públicamente.
 */
class Favorites extends BaseController
{
    public function toggle(int $listingId): ResponseInterface
    {
        $user    = $this->requireUser();
        $listing = service('listings')->find($listingId);

        if ($listing === null || ! service('listings')->canView($listing, $user)) {
            return $this->jsonError('La publicación no está disponible.', 404);
        }

        return $this->json(['ok' => true] + service('listings')->toggleFavorite($listing, $user->id));
    }
}
