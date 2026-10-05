<?php

declare(strict_types=1);

/**
 * Prueba de carga HTTP sencilla (sin dependencias): lanza solicitudes concurrentes con curl_multi durante un tiempo y
 * resume rendimiento y latencias por ruta.
 *
 *   php scripts/perf/loadtest.php <url_base> [concurrencia=10] [segundos=20] [archivo_de_rutas]
 *
 * El archivo de rutas tiene una ruta por línea, con peso opcional («5 /buscar?q=bicicleta» = 5 veces más frecuente);
 * por defecto se usa una mezcla típica de visitantes anónimos (portada, categorías, búsquedas, fichas, mapa del sitio).
 *
 * IMPORTANTE:
 *  - Úsalo contra un entorno de PRUEBAS parecido a producción (PHP-FPM + opcache + CI_ENVIRONMENT=production), nunca
 *    contra producción. El servidor interno de PHP (php -S) atiende de a una solicitud: sirve para medir latencia, no
 *    capacidad.
 *  - Para escenarios más completos (login, WebSocket, rampas) usa k6 o Locust; ver docs/RENDIMIENTO.md.
 */

if (PHP_SAPI !== 'cli') {
    exit("Solo por consola.\n");
}

$base        = rtrim($argv[1] ?? '', '/');
$concurrency = max((int) ($argv[2] ?? 10), 1);
$seconds     = max((int) ($argv[3] ?? 20), 1);
$routesFile  = $argv[4] ?? null;

if ($base === '' || ! preg_match('#^https?://#', $base)) {
    fwrite(STDERR, "Uso: php scripts/perf/loadtest.php <url_base> [concurrencia] [segundos] [archivo_de_rutas]\n");
    exit(1);
}

$weighted = [];
$lines    = $routesFile !== null ? (file($routesFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [
    '10 /', '6 /buscar?q=bicicleta', '4 /buscar?q=departamento+arriendo', '4 /buscar?q=notebook&orden=price_asc', '3 /buscar?type=PRODUCT&page=2',
    '3 /productos', '3 /servicios', '3 /propiedades?operacion=rent', '2 /solicitudes', '2 /profesionales', '2 /empresas', '2 /planes', '1 /sitemap.xml', '1 /api/health',
];
foreach ($lines as $line) {
    [$w, $path] = preg_match('/^(\d+)\s+(\/\S*)$/', trim($line), $m) === 1 ? [(int) $m[1], $m[2]] : [1, trim($line)];
    for ($i = 0; $i < $w; $i++) {
        $weighted[] = $path;
    }
}

$stats  = [];   // ruta => [tiempos..]
$errors = [];   // "estado ruta" => n
$multi  = curl_multi_init();
$active = [];
$total  = 0;
$start  = microtime(true);
$end    = $start + $seconds;

$launch = static function () use (&$active, $multi, $base, $weighted): void {
    $path = $weighted[array_rand($weighted)];
    $ch   = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_ENCODING => '', CURLOPT_HTTPHEADER => ['Accept: text/html,application/json']]);
    curl_multi_add_handle($multi, $ch);
    $active[(int) $ch] = [$ch, $path];
};

for ($i = 0; $i < $concurrency; $i++) {
    $launch();
}

while ($active !== []) {
    curl_multi_exec($multi, $running);
    curl_multi_select($multi, 0.2);

    while (($info = curl_multi_info_read($multi)) !== false) {
        $ch = $info['handle'];
        [, $path] = $active[(int) $ch];
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $time = (float) curl_getinfo($ch, CURLINFO_TOTAL_TIME);

        $stats[$path][] = $time;
        if ($info['result'] !== CURLE_OK || $code >= 400) {
            $key          = ($info['result'] !== CURLE_OK ? 'error de red' : (string) $code) . ' ' . $path;
            $errors[$key] = ($errors[$key] ?? 0) + 1;
        }
        $total++;

        curl_multi_remove_handle($multi, $ch);
        curl_close($ch);
        unset($active[(int) $ch]);

        if (microtime(true) < $end) {
            $launch();
        }
    }
}

$elapsed = microtime(true) - $start;
$all     = array_merge(...array_values($stats));
sort($all);
$pct = static fn (array $v, float $p): float => $v === [] ? 0.0 : $v[(int) min(count($v) - 1, floor($p * count($v)))] * 1000;

printf("\n%s · concurrencia %d · %.0f s\n", $base, $concurrency, $elapsed);
printf("%d solicitudes · %.1f solicitudes/s · errores: %d\n", $total, $total / $elapsed, array_sum($errors));
printf("latencia ms  p50 %.0f · p90 %.0f · p95 %.0f · p99 %.0f · máx %.0f\n\n", $pct($all, 0.50), $pct($all, 0.90), $pct($all, 0.95), $pct($all, 0.99), end($all) * 1000);

printf("%-48s %6s %8s %8s %8s\n", 'ruta', 'n', 'p50', 'p95', 'máx');
ksort($stats);
foreach ($stats as $path => $times) {
    sort($times);
    printf("%-48s %6d %7.0fms %7.0fms %7.0fms\n", substr($path, 0, 48), count($times), $pct($times, 0.5), $pct($times, 0.95), end($times) * 1000);
}

if ($errors !== []) {
    echo "\nErrores:\n";
    foreach ($errors as $what => $n) {
        echo "  {$n} × {$what}\n";
    }
}
