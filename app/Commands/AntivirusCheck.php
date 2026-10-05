<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\Antivirus\ClamAvScanner;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Diagnóstico del antivirus: ¿clamd responde y detecta virus? Analiza el archivo de prueba EICAR (inofensivo,
 * estándar de la industria para probar antivirus) que se genera en un archivo temporal.
 */
class AntivirusCheck extends BaseCommand
{
    protected $group       = 'YoBusco';
    protected $name        = 'app:antivirus-check';
    protected $description = 'Comprueba que el antivirus (clamd) responde y detecta la firma de prueba EICAR.';
    protected $usage       = 'app:antivirus-check';

    /** Cadena de prueba EICAR (no es un virus; los antivirus la detectan a propósito). */
    private const EICAR = 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';

    public function run(array $params): int
    {
        $config = config('Platform');
        CLI::write('Driver: ' . $config->antivirusDriver . ($config->antivirusFailOpen ? ' (fail-open)' : ' (fail-closed)'));

        $scanner = service('malwareScanner');
        if (! $scanner->isActive()) {
            CLI::write('El antivirus está desactivado (platform.antivirusDriver = none). Las subidas quedan marcadas como "sin analizar".', 'yellow');

            return EXIT_SUCCESS;
        }

        if ($scanner instanceof ClamAvScanner) {
            if (! $scanner->ping()) {
                CLI::error('clamd no responde. Revisa que esté en ejecución y platform.antivirusHost / antivirusPort / antivirusSocket.');

                return EXIT_ERROR;
            }
            CLI::write('✔ clamd responde: ' . ($scanner->version() ?? 'versión desconocida'), 'green');
        }

        $path = tempnam(sys_get_temp_dir(), 'eicar');
        file_put_contents($path, self::EICAR);
        $clean = tempnam(sys_get_temp_dir(), 'clean');
        file_put_contents($clean, 'Este archivo es inofensivo.');

        try {
            $eicar = $scanner->scan($path);
            $ok    = $scanner->scan($clean);
        } finally {
            @unlink($path);
            @unlink($clean);
        }

        if (! $eicar->isInfected()) {
            CLI::error('✘ El archivo de prueba EICAR NO fue detectado (' . $eicar->status . ($eicar->message ? ': ' . $eicar->message : '') . '). El antivirus no está protegiendo.');

            return EXIT_ERROR;
        }
        CLI::write('✔ Detecta la firma de prueba: ' . $eicar->signature, 'green');

        if (! $ok->isClean()) {
            CLI::error('✘ Un archivo limpio no salió como limpio (' . $ok->status . ').');

            return EXIT_ERROR;
        }
        CLI::write('✔ Un archivo limpio pasa sin problemas.', 'green');

        return EXIT_SUCCESS;
    }
}
