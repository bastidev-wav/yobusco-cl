<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Envía una alerta de prueba por cada destino configurado (Sentry, correo, webhook) e informa el resultado de cada uno.
 * Úsalo después de poner monitoring.* en el `.env`, y de vez en cuando para confirmar que las alertas siguen llegando.
 */
class AlertTest extends BaseCommand
{
    protected $group       = 'YoBusco';
    protected $name        = 'app:alert-test';
    protected $description = 'Envía una alerta de prueba a Sentry, al correo y al webhook configurados.';
    protected $usage       = 'app:alert-test';

    public function run(array $params): int
    {
        $alerts = service('alerts');
        if (! $alerts->enabled()) {
            CLI::write('No hay destinos configurados. Define al menos uno en .env: monitoring.sentryDsn, monitoring.alertEmail o monitoring.alertWebhook.', 'yellow');

            return EXIT_ERROR;
        }

        $results = $alerts->notify('Alerta de prueba', 'Si lees esto, las alertas de YoBusco funcionan. Enviada por `php spark app:alert-test` el ' . date('d-m-Y H:i:s') . '.');

        $failed = 0;
        foreach ($results as $destination => $result) {
            if ($result === 'ok') {
                CLI::write("✔ {$destination}: enviada", 'green');
            } else {
                $failed++;
                CLI::error("✘ {$destination}: {$result}");
            }
        }

        if ($failed === 0) {
            CLI::write('Revisa que la alerta llegó a cada destino (el correo puede tardar unos segundos).');
        }

        return $failed === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
