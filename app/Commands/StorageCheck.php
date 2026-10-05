<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Storage\StorageException;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Diagnóstico del almacenamiento: guarda, lee y borra un archivo de prueba en el disco indicado. Sirve para validar
 * las credenciales y los permisos de un bucket S3 antes de cambiar `platform.storageDisk`.
 *
 *   php spark app:storage-check              # el disco de las subidas nuevas (platform.storageDisk)
 *   php spark app:storage-check --disk s3
 */
class StorageCheck extends BaseCommand
{
    protected $group       = 'YoBusco';
    protected $name        = 'app:storage-check';
    protected $description = 'Comprueba que el disco de almacenamiento guarda, lee y borra archivos.';
    protected $usage       = 'app:storage-check [--disk local|s3]';
    protected $options     = ['--disk' => 'Disco a probar (por defecto, el de platform.storageDisk).'];

    public function run(array $params): int
    {
        $manager = service('storage');
        $name    = CLI::getOption('disk');
        $name    = is_string($name) && $name !== '' ? $name : (string) config('Platform')->storageDisk;

        CLI::write("Disco: {$name}" . ($name === (string) config('Platform')->storageDisk ? ' (el de las subidas nuevas)' : ''));

        $probe = tempnam(sys_get_temp_dir(), 'yb-probe-');
        $key   = 'healthcheck/' . bin2hex(random_bytes(8)) . '.txt';
        $body  = 'YoBusco ' . date('c') . ' ' . bin2hex(random_bytes(8));
        file_put_contents($probe, $body);

        try {
            $disk  = $manager->disk($name);
            $start = microtime(true);

            $disk->put($key, $probe, 'text/plain');
            CLI::write('✔ Escritura correcta.', 'green');

            if (! $disk->exists($key)) {
                CLI::error('✘ El archivo recién guardado no aparece (exists).');

                return EXIT_ERROR;
            }

            if ($disk->get($key) !== $body) {
                CLI::error('✘ El contenido leído no coincide con el guardado.');

                return EXIT_ERROR;
            }
            CLI::write('✔ Lectura correcta (el contenido coincide).', 'green');

            $disk->delete($key);
            if ($disk->exists($key) || $disk->get($key) !== null) {
                CLI::error('✘ El archivo de prueba sigue existiendo después de borrarlo.');

                return EXIT_ERROR;
            }
            CLI::write('✔ Borrado correcto.', 'green');
            CLI::write(sprintf('Ciclo completo en %.0f ms.', (microtime(true) - $start) * 1000));
        } catch (StorageException $e) {
            CLI::error('✘ ' . $e->getMessage());

            return EXIT_ERROR;
        } finally {
            @unlink($probe);
        }

        return EXIT_SUCCESS;
    }
}
