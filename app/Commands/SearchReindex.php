<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\Search\SearchEngineFactory;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Reconstruye el índice de búsqueda con el motor configurado (MySQL FULLTEXT por defecto; útil al
 * cambiar de motor — Meilisearch/OpenSearch — o tras importar datos).
 */
class SearchReindex extends BaseCommand
{
    protected $group       = 'YoBusco';
    protected $name        = 'search:reindex';
    protected $description = 'Reconstruye el índice de búsqueda de todas las publicaciones visibles.';
    protected $usage       = 'search:reindex [--driver=database]';
    protected $options     = ['--driver' => 'Motor a usar (por defecto el configurado en platform.searchEngine).'];

    public function run(array $params): int
    {
        $driver = CLI::getOption('driver');
        $engine = (new SearchEngineFactory())->make(is_string($driver) ? $driver : null);

        CLI::write('Motor: ' . $engine->name());
        $start = microtime(true);
        $count = $engine->reindexAll();

        CLI::write(sprintf('✔ %d publicaciones indexadas en %.1f s.', $count, microtime(true) - $start), 'green');

        return EXIT_SUCCESS;
    }
}
