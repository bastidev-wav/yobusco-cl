<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Autocompletado de comunas (público, con caché del navegador).
 */
class Geo extends BaseController
{
    public function communes(): ResponseInterface
    {
        $items = array_map(static fn (array $c): array => [
            'id' => (int) $c['id'], 'name' => $c['name'], 'region' => $c['region_name'], 'lat' => (float) $c['lat'], 'lng' => (float) $c['lng'],
        ], service('geo')->search((string) $this->request->getGet('q'), 10));

        return $this->json(['ok' => true, 'items' => $items])->setHeader('Cache-Control', 'public, max-age=300');
    }
}
