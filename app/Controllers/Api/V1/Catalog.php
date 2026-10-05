<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * Catálogos para armar publicaciones: categorías (con subcategorías) y comunas de Chile.
 */
class Catalog extends ApiController
{
    public function categories(): ResponseInterface
    {
        $out = [];
        foreach (service('categories')->tree() as $category) {
            $out[] = [
                'id' => (int) $category['id'], 'name' => $category['name'], 'slug' => $category['slug'],
                'subcategories' => array_map(static fn (array $s): array => ['id' => (int) $s['id'], 'name' => $s['name'], 'slug' => $s['slug']], $category['subs']),
            ];
        }

        return $this->ok($out);
    }

    public function communes(): ResponseInterface
    {
        $regionId = (int) $this->request->getGet('region_id');
        $out      = [];

        foreach (service('geo')->communes() as $commune) {
            if ($regionId > 0 && (int) $commune['region_id'] !== $regionId) {
                continue;
            }
            $out[] = ['id' => (int) $commune['id'], 'name' => $commune['name'], 'region_id' => (int) $commune['region_id'], 'province' => $commune['province'] ?? null];
        }

        return $this->ok($out);
    }
}
