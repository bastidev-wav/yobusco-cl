<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Storage\StorageException;
use App\Libraries\Storage\StorageManager;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Mueve los archivos ya subidos de un disco a otro (p. ej. de `local` a `s3`) sin cortar el servicio: cada medio se
 * copia entero, recién entonces se cambia su `media_assets.disk` y, solo si se pide, se borra del disco de origen.
 * Es seguro repetirlo: lo que ya está en el destino se salta.
 *
 *   php spark app:storage-migrate --to s3 --dry-run        # cuenta lo que se movería
 *   php spark app:storage-migrate --to s3                  # copia (el origen se conserva)
 *   php spark app:storage-migrate --to s3 --delete-source  # copia y borra del origen lo copiado
 *
 * Orden recomendado: 1) app:storage-check --disk s3  2) app:storage-migrate --to s3  3) platform.storageDisk = s3.
 */
class StorageMigrate extends BaseCommand
{
    protected $group       = 'YoBusco';
    protected $name        = 'app:storage-migrate';
    protected $description = 'Mueve los archivos subidos de un disco de almacenamiento a otro.';
    protected $usage       = 'app:storage-migrate --to s3 [--from local] [--delete-source] [--limit N] [--dry-run]';
    protected $options     = [
        '--to'            => 'Disco de destino (local o s3). Obligatorio.',
        '--from'          => 'Mueve solo los medios de este disco (por defecto, los de cualquier otro).',
        '--delete-source' => 'Borra del disco de origen los archivos ya copiados con éxito.',
        '--limit'         => 'Máximo de medios a procesar en esta corrida.',
        '--dry-run'       => 'No copia nada: solo informa cuántos medios y bytes se moverían.',
    ];

    private const CHUNK = 100;

    public function run(array $params): int
    {
        $to = (string) CLI::getOption('to');
        if (! in_array($to, StorageManager::names(), true)) {
            CLI::error('Indica el disco de destino: --to s3 (o --to local).');

            return EXIT_ERROR;
        }

        $from         = CLI::getOption('from');
        $deleteSource = CLI::getOption('delete-source') !== null;
        $dryRun       = CLI::getOption('dry-run') !== null;
        $limit        = (int) (CLI::getOption('limit') ?? 0);
        $manager      = service('storage');
        $db           = db_connect();

        try {
            $target = $manager->disk($to);
        } catch (StorageException $e) {
            CLI::error($e->getMessage());

            return EXIT_ERROR;
        }

        $stats  = ['assets' => 0, 'files' => 0, 'bytes' => 0, 'failed' => 0, 'warnings' => 0];
        $lastId = 0;

        do {
            $builder = $db->table('media_assets')->where('deleted_at IS NULL')->where('original_path IS NOT NULL')->where('disk !=', $to)->where('id >', $lastId)->orderBy('id', 'ASC');
            if (is_string($from) && $from !== '') {
                $builder->where('disk', $from);
            }
            $rows = $builder->limit($limit > 0 ? min(self::CHUNK, $limit - $stats['assets'] - $stats['failed']) : self::CHUNK)->get()->getResultArray();

            foreach ($rows as $row) {
                $lastId = (int) $row['id'];
                $this->moveAsset($row, $target, $manager, $deleteSource, $dryRun, $stats);
            }
        } while ($rows !== [] && ($limit === 0 || $stats['assets'] + $stats['failed'] < $limit));

        CLI::write(sprintf(
            "%s: %d medios · %d archivos · %.1f MB%s",
            $dryRun ? 'Se moverían' : 'Movidos',
            $stats['assets'],
            $stats['files'],
            $stats['bytes'] / 1048576,
            $stats['failed'] > 0 ? " · {$stats['failed']} con error (siguen en su disco; vuelve a ejecutar el comando)" : '',
        ), $stats['failed'] > 0 ? 'yellow' : 'green');

        if ($stats['warnings'] > 0) {
            CLI::write("{$stats['warnings']} archivos no se pudieron borrar del origen (quedan huérfanos allí).", 'yellow');
        }

        return $stats['failed'] > 0 ? EXIT_ERROR : EXIT_SUCCESS;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, int>   $stats
     */
    private function moveAsset(array $row, \App\Libraries\Storage\StorageDisk $target, StorageManager $manager, bool $deleteSource, bool $dryRun, array &$stats): void
    {
        $keys = [];
        foreach (['original_path' => (string) $row['mime'], 'large_path' => null, 'medium_path' => null, 'thumb_path' => null] as $column => $mime) {
            if (! empty($row[$column])) {
                $keys[(string) $row[$column]] = $mime ?? 'image/' . (($row['variant_format'] ?? '') ?: 'webp');
            }
        }

        if ($dryRun) {
            $stats['assets']++;
            $stats['files'] += count($keys);
            $stats['bytes'] += (int) $row['bytes'];

            return;
        }

        try {
            $source = $manager->disk((string) $row['disk']);

            foreach ($keys as $key => $mime) {
                $copied = $source->withLocalFile($key, static function (string $path) use ($target, $key, $mime): bool {
                    $target->put($key, $path, $mime);

                    return true;
                });

                // El original es imprescindible; una variante que no existe en el origen se generará de nuevo si hace falta.
                if ($copied !== true && $key === (string) $row['original_path']) {
                    throw new StorageException("El archivo original {$key} no existe en el disco {$row['disk']}.");
                }
            }
        } catch (StorageException $e) {
            $stats['failed']++;
            CLI::write("  medio #{$row['id']}: {$e->getMessage()}", 'red');

            return;
        }

        db_connect()->table('media_assets')->where('id', (int) $row['id'])->update(['disk' => $target->name()]);
        $stats['assets']++;
        $stats['files'] += count($keys);
        $stats['bytes'] += (int) $row['bytes'];

        if ($deleteSource) {
            foreach (array_keys($keys) as $key) {
                try {
                    $manager->disk((string) $row['disk'])->delete($key);
                } catch (StorageException) {
                    $stats['warnings']++;
                }
            }
        }
    }
}
