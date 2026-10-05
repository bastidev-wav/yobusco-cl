<?php

declare(strict_types=1);

/**
 * Analiza las consultas SELECT que ejecutó la aplicación (registro general de MariaDB en la tabla mysql.general_log):
 * las repite midiendo el tiempo y muestra su plan de ejecución, marcando las sospechosas (recorrido completo de tabla,
 * tablas temporales, ordenamiento en archivo).
 *
 * Uso (base de PRUEBAS con datos sintéticos, nunca producción):
 *   mysql -e "SET GLOBAL log_output='TABLE'; TRUNCATE mysql.general_log; SET GLOBAL general_log=1"
 *   curl http://127.0.0.1:8092/...            # las páginas que se quieren medir
 *   mysql -e "SET GLOBAL general_log=0"
 *   php scripts/perf/analyze-queries.php yobusco_perf [mínimo_ms]
 */

$database = $argv[1] ?? 'yobusco_perf';
$minMs    = (float) ($argv[2] ?? 0);

$pdo = new PDO('mysql:host=127.0.0.1;dbname=' . $database . ';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$log = new PDO('mysql:host=127.0.0.1;dbname=mysql;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$rows = $log->query("SELECT CAST(argument AS CHAR) AS sql_text FROM general_log WHERE command_type = 'Query' AND argument LIKE 'SELECT%' ORDER BY event_time")->fetchAll(PDO::FETCH_COLUMN);

$seen = [];
$out  = [];
foreach ($rows as $sql) {
    $key = md5(preg_replace('/\d+/', 'N', (string) $sql));
    if (isset($seen[$key])) {
        continue;
    }
    $seen[$key] = true;

    $start = microtime(true);
    try {
        $pdo->query($sql)->fetchAll();
        $ms = (microtime(true) - $start) * 1000;
        $plan = $pdo->query('EXPLAIN ' . $sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        continue;
    }

    $flags = [];
    foreach ($plan as $step) {
        $extra = (string) ($step['Extra'] ?? '');
        if (($step['type'] ?? '') === 'ALL' && (int) ($step['rows'] ?? 0) > 1000) {
            $flags[] = "ALL en {$step['table']} (~{$step['rows']} filas)";
        }
        if (str_contains($extra, 'Using temporary')) {
            $flags[] = "tabla temporal en {$step['table']}";
        }
        if (str_contains($extra, 'Using filesort') && (int) ($step['rows'] ?? 0) > 1000) {
            $flags[] = "filesort en {$step['table']} (~{$step['rows']} filas)";
        }
    }

    $out[] = ['ms' => $ms, 'sql' => preg_replace('/\s+/', ' ', (string) $sql), 'flags' => $flags, 'plan' => $plan];
}

usort($out, static fn (array $a, array $b): int => $b['ms'] <=> $a['ms']);

foreach ($out as $q) {
    if ($q['ms'] < $minMs) {
        continue;
    }
    printf("%8.1f ms  %s%s\n", $q['ms'], substr($q['sql'], 0, 150), $q['sql'] !== '' && strlen($q['sql']) > 150 ? '…' : '');
    foreach ($q['flags'] as $flag) {
        echo "             ⚠ {$flag}\n";
    }
}
printf("\n%d consultas distintas; total %.0f ms\n", count($out), array_sum(array_column($out, 'ms')));
