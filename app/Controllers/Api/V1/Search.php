<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Services\Search\SearchCriteria;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * GET /api/v1/search: búsqueda pública con los mismos filtros del sitio (q, type, categoria, comuna, precio_min,
 * precio_max, operacion, dormitorios, orden, page, per_page…). Solo publicaciones visibles y datos públicos.
 */
class Search extends ApiController
{
    public function index(): ResponseInterface
    {
        $criteria = SearchCriteria::fromArray($this->request->getGet() ?? [], 20);
        $result   = service('search')->search($criteria);

        return $this->page(array_map(static fn ($l): array => service('apiListings')->presentPublic($l), $result->items), $result->total, $result->page, $result->perPage);
    }
}
