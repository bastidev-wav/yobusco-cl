<?php

declare(strict_types=1);

/**
 * Archivos de writable/uploads que ninguna fila de media_assets referencia (restos de pruebas o de cargas fallidas).
 *
 *   php scripts/uploads-orphans.php            lista (no borra nada)
 *   php scripts/uploads-orphans.php --delete   borra los huérfanos con más de 1 hora (una subida en curso aún no está en la base)
 *
 * Solo toca archivos que NO están en la base de datos; los borrados lógicos (deleted_at) siguen contando como
 * referenciados. Usa las credenciales de .env (base `database.default`).
 */

$root = dirname(__DIR__);
$env  = [];
foreach (file($root . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    if (preg_match('/^\s*([\w.]+)\s*=\s*(.*)$/', $line, $m) === 1 && $line[0] !== '#') {
        $env[$m[1]] = trim($m[2], " \t'\"");
    }
}

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $env['database.default.hostname'] ?? 'localhost', $env['database.default.port'] ?? '3306', $env['database.default.database'] ?? 'yobusco'),
    $env['database.default.username'] ?? 'root',
    $env['database.default.password'] ?? '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$norm = static fn (string $p): string => ltrim(str_replace('\\', '/', $p), '/');

$referenced = [];
foreach ($pdo->query('SELECT original_path, large_path, medium_path, thumb_path FROM media_assets') as $row) {
    foreach ($row as $path) {
        if (is_string($path) && $path !== '') {
            $referenced[$norm($path)] = true;
        }
    }
}

// Las variantes se guardan con rutas relativas a distintas carpetas: se compara por «los últimos tramos» de la ruta.
$byName = [];
foreach (array_keys($referenced) as $path) {
    $byName[basename($path)] = true;
}

$base    = realpath($root . '/writable/uploads');
$orphans = [];
$bytes   = 0;
$files   = 0;
$it      = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));

foreach ($it as $file) {
    if (! $file->isFile() || $file->getFilename() === 'index.html') {
        continue;
    }
    $files++;

    if (! isset($byName[$file->getFilename()])) {
        $orphans[] = $file->getPathname();
        $bytes    += $file->getSize();
    }
}

printf("Archivos: %d · referenciados en la base: %d · huérfanos: %d (%.1f MB)\n", $files, count($referenced), count($orphans), $bytes / 1048576);

$delete = in_array('--delete', $argv, true);
$gone   = 0;
foreach ($orphans as $path) {
    $age = (time() - (int) filemtime($path)) / 3600;
    if (! $delete) {
        continue;
    }
    if ($age < 1) {
        echo "  se conserva (menos de 1 hora): {$path}\n";

        continue;
    }
    if (@unlink($path)) {
        $gone++;
    }
}

echo $delete ? "Borrados: {$gone}\n" : "Nada se borró. Para borrar: php scripts/uploads-orphans.php --delete\n";
