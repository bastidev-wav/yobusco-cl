<?php

declare(strict_types=1);

namespace App\Services\Search;

/**
 * Selecciona el motor de búsqueda según `platform.searchEngine`.
 *
 * Motores disponibles: database (MySQL FULLTEXT) y meilisearch (ver docs/INTEGRACIONES.md).
 * Para incorporar OpenSearch/Elasticsearch u otro: implemente SearchEngineInterface
 * (indexando con SearchDocumentBuilder::build()), agregue su clave al `match` y configure
 * sus credenciales en `.env`. Las colas ya incluyen IndexListingJob para mantener el índice
 * sincronizado de forma asíncrona.
 */
class SearchEngineFactory
{
    public function make(?string $driver = null): SearchEngineInterface
    {
        $driver ??= (string) platform()->searchEngine;

        return match ($driver) {
            'database'    => new DatabaseSearchEngine(),
            'meilisearch' => new MeilisearchSearchEngine(
                platform()->meilisearchUrl, platform()->meilisearchKey, platform()->meilisearchIndex, platform()->meilisearchTimeout,
            ),
            'opensearch', 'elasticsearch' => throw new \RuntimeException(
                "El motor «{$driver}» está contemplado en la arquitectura pero aún no tiene adaptador. "
                . 'Implementa SearchEngineInterface y regístralo en SearchEngineFactory (ver docs/ARQUITECTURA.md).',
            ),
            default => throw new \RuntimeException("Motor de búsqueda desconocido: {$driver}"),
        };
    }
}
