<?php

declare(strict_types=1);

namespace App\Services\Search;

/**
 * Motor de búsqueda intercambiable. La aplicación solo conoce esta interfaz, de modo que
 * MySQL FULLTEXT (DatabaseSearchEngine) pueda reemplazarse por Meilisearch, OpenSearch o
 * Elasticsearch sin tocar controladores ni servicios: basta con implementar esta interfaz,
 * indexar documentos con SearchDocumentBuilder y elegir el driver en `platform.searchEngine`
 * (ver SearchEngineFactory).
 */
interface SearchEngineInterface
{
    public function name(): string;

    public function search(SearchCriteria $criteria): SearchResult;

    /** Crea o actualiza el documento de una publicación en el índice. */
    public function index(int $listingId): void;

    /** Quita una publicación del índice. */
    public function remove(int $listingId): void;

    /** Reindexa todo. Devuelve la cantidad de documentos procesados. */
    public function reindexAll(): int;
}
