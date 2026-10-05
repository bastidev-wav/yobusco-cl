<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Entities\Listing;

/**
 * Resultado paginado de una búsqueda.
 */
final class SearchResult
{
    /**
     * @param list<Listing> $items
     */
    public function __construct(
        public readonly array $items,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
        public readonly bool $relaxed = false,
        public readonly string $engine = 'database',
    ) {
    }

    public function pages(): int
    {
        return max((int) ceil($this->total / max($this->perPage, 1)), 1);
    }

    public function isEmpty(): bool
    {
        return $this->total === 0;
    }
}
