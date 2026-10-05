<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Procesa la cola de trabajos (driver "database"): imágenes, moderación, correos, índice de búsqueda…
 *
 *   php spark queue:work                 # bucle continuo (supervisor/systemd)
 *   php spark queue:work --once          # procesa lo pendiente y termina (cron cada minuto)
 */
class QueueWork extends BaseCommand
{
    protected $group       = 'YoBusco';
    protected $name        = 'queue:work';
    protected $description = 'Procesa los trabajos pendientes de la cola.';
    protected $usage       = 'queue:work [--once] [--queue=nombre] [--sleep=3] [--max-jobs=0]';
    protected $options     = [
        '--once'     => 'Procesa lo que haya y termina.',
        '--queue'    => 'Procesa solo una cola (images, search, matching, mail, default).',
        '--sleep'    => 'Segundos de espera cuando no hay trabajos (por defecto 3).',
        '--max-jobs' => 'Termina tras N trabajos (útil para reiniciar el proceso periódicamente).',
    ];

    public function run(array $params): int
    {
        $once    = array_key_exists('once', $params) || CLI::getOption('once') !== null;
        $queue   = CLI::getOption('queue');
        $sleep   = max((int) (CLI::getOption('sleep') ?? 3), 1);
        $maxJobs = (int) (CLI::getOption('max-jobs') ?? 0);
        $total   = 0;

        if (config('Platform')->queueDriver === 'sync') {
            CLI::write('El driver de cola es "sync": los trabajos se ejecutan en el momento y no hay nada que procesar.', 'yellow');
            CLI::write('Para usar un worker, define platform.queueDriver = database en el .env.');

            return EXIT_SUCCESS;
        }

        CLI::write('Worker iniciado' . ($queue ? " (cola {$queue})" : '') . '. Ctrl+C para detener.', 'green');

        do {
            $done   = service('queue')->work(50, is_string($queue) ? $queue : null);
            $total += $done;

            if ($done > 0) {
                CLI::write(date('H:i:s') . " · {$done} trabajos procesados (total {$total})");
            }

            if ($maxJobs > 0 && $total >= $maxJobs) {
                CLI::write('Límite de trabajos alcanzado; saliendo.');
                break;
            }

            if (! $once && $done === 0) {
                sleep($sleep);
            }
        } while (! $once);

        $stats = service('queue')->stats();
        CLI::write('Estado de la cola: ' . json_encode($stats));

        return EXIT_SUCCESS;
    }
}
