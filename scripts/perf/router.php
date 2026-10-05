<?php

declare(strict_types=1);

/**
 * Router del servidor interno de PHP para medir rendimiento contra OTRA base de datos (por defecto `yobusco_perf`), sin tocar
 * el `.env` ni la base de desarrollo:
 *
 *   PERF_DB=yobusco_perf php -S 127.0.0.1:8092 -t public scripts/perf/router.php
 *
 * Fija la base antes de que CodeIgniter lea su configuración (los valores ya definidos en $_SERVER/$_ENV tienen prioridad
 * sobre el `.env`). SOLO para pruebas locales: no usar en producción.
 */

$database = getenv('PERF_DB') ?: 'yobusco_perf';
foreach (['database.default.database'] as $key) {
    $_SERVER[$key] = $_ENV[$key] = $database;
    putenv("{$key}={$database}");
}

// La caché de la prueba va en su propia carpeta: si no, la portada de la base de pruebas podría verse en el sitio de desarrollo.
$cacheDir = dirname(__DIR__, 2) . '/writable/cache_perf/';
if (! is_dir($cacheDir)) {
    mkdir($cacheDir, 0775, true);
}
$_SERVER['cache.file.storePath'] = $_ENV['cache.file.storePath'] = $cacheDir;
putenv("cache.file.storePath={$cacheDir}");

// Para medir como en producción (sin barra de depuración): PERF_ENV=production
if (($environment = getenv('PERF_ENV')) !== false && $environment !== '') {
    $_SERVER['CI_ENVIRONMENT'] = $_ENV['CI_ENVIRONMENT'] = $environment;
    putenv("CI_ENVIRONMENT={$environment}");
}

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$file = dirname(__DIR__, 2) . '/public' . $path;

// Archivos estáticos: los sirve el propio servidor.
if ($path !== '/' && is_file($file)) {
    return false;
}

require dirname(__DIR__, 2) . '/public/index.php';
