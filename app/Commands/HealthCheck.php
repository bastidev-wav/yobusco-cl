<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Monitoring;
use Config\Platform;
use Throwable;

/**
 * Revisión de salud del sistema para el cron o para quien opera. Código de salida como un chequeo de Nagios:
 * 0 = todo bien · 1 = hay avisos · 2 = hay fallos.
 *
 *   php spark app:health-check                # imprime el estado
 *   php spark app:health-check --notify       # además alerta (Sentry/correo/webhook) cuando algo está mal
 *   php spark app:health-check --json         # salida para máquinas
 *
 * Cron recomendado (cada 5 minutos):  * /5 * * * *  php /ruta/spark app:health-check --notify
 *
 * Con --notify avisa cuando aparece un problema, lo repite cada `monitoring.healthRepeatMinutes` mientras siga y avisa
 * cuando se recupera. Para vigilar que ESTE cron siga vivo, usa además un monitor externo sobre /api/health.
 */
class HealthCheck extends BaseCommand
{
    private const OK   = 'ok';
    private const WARN = 'warn';
    private const FAIL = 'fail';

    protected $group       = 'YoBusco';
    protected $name        = 'app:health-check';
    protected $description = 'Revisa base de datos, cola, pagos, almacenamiento, disco y servicios; con --notify alerta si algo falla.';
    protected $usage       = 'app:health-check [--notify] [--json]';
    protected $options     = [
        '--notify' => 'Envía una alerta (según monitoring.*) cuando hay un problema, y otra cuando se recupera.',
        '--json'   => 'Imprime el resultado como JSON.',
    ];

    public function run(array $params): int
    {
        $checks = [];
        foreach ([
            'base de datos'  => fn (): array => $this->database(),
            'cola'           => fn (): array => $this->queue(),
            'mantención'     => fn (): array => $this->maintenance(),
            'pagos'          => fn (): array => $this->payments(),
            'almacenamiento' => fn (): array => $this->storage(),
            'disco'          => fn (): array => $this->disk(),
            'búsqueda'       => fn (): array => $this->search(),
            'antivirus'      => fn (): array => $this->antivirus(),
            'tiempo real'    => fn (): array => $this->realtime(),
        ] as $name => $check) {
            try {
                $checks[$name] = $check();
            } catch (Throwable $e) {
                $checks[$name] = [self::FAIL, 'la revisión falló: ' . $e->getMessage()];
            }
        }

        $worst = self::OK;
        foreach ($checks as [$status]) {
            $worst = $status === self::FAIL || $worst === self::FAIL ? self::FAIL : ($status === self::WARN ? self::WARN : $worst);
        }

        if (CLI::getOption('json') !== null) {
            CLI::write((string) json_encode([
                'status' => $worst, 'checks' => array_map(static fn (array $c): array => ['status' => $c[0], 'detail' => $c[1]], $checks),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } else {
            foreach ($checks as $name => [$status, $detail]) {
                CLI::write(sprintf('%s %-15s %s', $this->icon($status), $name, $detail), $status === self::OK ? 'green' : ($status === self::WARN ? 'yellow' : 'red'));
            }
        }

        if (CLI::getOption('notify') !== null) {
            $this->notify($checks, $worst);
        }

        return match ($worst) {
            self::FAIL => 2,
            self::WARN => 1,
            default    => EXIT_SUCCESS,
        };
    }

    private function icon(string $status): string
    {
        return match ($status) {
            self::OK   => '✔',
            self::WARN => '▲',
            default    => '✘',
        };
    }

    // ------------------------------------------------------------------
    // Revisiones: cada una devuelve [estado, detalle]
    // ------------------------------------------------------------------

    /** @return array{0: string, 1: string} */
    private function database(): array
    {
        $start = microtime(true);
        db_connect()->query('SELECT 1');
        $ms = (microtime(true) - $start) * 1000;

        return [$ms > 500 ? self::WARN : self::OK, sprintf('responde en %.0f ms', $ms)];
    }

    /** @return array{0: string, 1: string} */
    private function queue(): array
    {
        if (config(Platform::class)->queueDriver !== 'database') {
            return [self::OK, 'driver sync: los trabajos se ejecutan al instante'];
        }

        $db      = db_connect();
        $limit   = config(Monitoring::class)->healthQueueStuckMinutes;
        $stuck   = $db->table('jobs')->where('status', 'pending')->where('available_at <', date('Y-m-d H:i:s', time() - $limit * 60))->countAllResults();
        $pending = $db->table('jobs')->where('status', 'pending')->countAllResults();
        $failed  = $db->table('jobs')->where('status', 'failed')->where('finished_at >', date('Y-m-d H:i:s', time() - 86400))->countAllResults();

        if ($stuck > 0) {
            return [self::FAIL, "{$stuck} trabajos esperan hace más de {$limit} min: ¿está corriendo `php spark queue:work`?"];
        }
        if ($failed > 0) {
            return [self::WARN, "{$failed} trabajos fallaron en las últimas 24 h ({$pending} pendientes)"];
        }

        return [self::OK, "{$pending} pendientes, sin fallos en 24 h"];
    }

    /** @return array{0: string, 1: string} */
    private function maintenance(): array
    {
        $last  = (int) cache('maintenance_last_run');
        $limit = config(Monitoring::class)->healthMaintenanceMinutes;

        if ($last === 0) {
            return [self::WARN, 'sin registro de ejecución: ¿está programado `php spark app:maintenance` en el cron?'];
        }

        $minutes = (int) floor((time() - $last) / 60);

        return $minutes > $limit
            ? [self::FAIL, "la última mantención fue hace {$minutes} min (máximo {$limit}): revisa el cron"]
            : [self::OK, "última ejecución hace {$minutes} min"];
    }

    /** @return array{0: string, 1: string} */
    private function payments(): array
    {
        $db      = db_connect();
        $limit   = config(Monitoring::class)->healthPaymentPendingMinutes;
        $stuck   = $db->table('payments')->where('status', 'pending')->where('created_at <', date('Y-m-d H:i:s', time() - $limit * 60))
            ->where('created_at >', date('Y-m-d H:i:s', time() - 7 * 86400))->countAllResults();
        $pastDue = $db->table('subscriptions')->where('status', 'past_due')->countAllResults();

        if ($stuck > 0) {
            return [self::WARN, "{$stuck} pagos pendientes hace más de {$limit} min (últimos 7 días); {$pastDue} suscripciones con pago atrasado"];
        }

        return [self::OK, "sin pagos atascados; {$pastDue} suscripciones con pago atrasado"];
    }

    /** @return array{0: string, 1: string} */
    private function storage(): array
    {
        $name  = (string) config(Platform::class)->storageDisk;
        $probe = tempnam(sys_get_temp_dir(), 'yb-hc-');
        $key   = 'healthcheck/' . bin2hex(random_bytes(6)) . '.txt';
        $body  = 'ok ' . bin2hex(random_bytes(6));
        file_put_contents($probe, $body);

        try {
            $disk  = service('storage')->disk($name);
            $start = microtime(true);
            $disk->put($key, $probe, 'text/plain');
            $read = $disk->get($key);
            $disk->delete($key);

            if ($read !== $body) {
                return [self::FAIL, "el disco {$name} no devuelve lo que se guardó"];
            }

            return [(microtime(true) - $start) > 3 ? self::WARN : self::OK, sprintf("disco {$name}: escribe, lee y borra en %.0f ms", (microtime(true) - $start) * 1000)];
        } catch (Throwable $e) {
            return [self::FAIL, "disco {$name}: " . $e->getMessage()];
        } finally {
            @unlink($probe);
        }
    }

    /** @return array{0: string, 1: string} */
    private function disk(): array
    {
        $free  = @disk_free_space(WRITEPATH);
        $total = @disk_total_space(WRITEPATH);
        if ($free === false || $total === false || $total <= 0) {
            return [self::WARN, 'no se pudo leer el espacio del disco'];
        }

        $percent = $free / $total * 100;
        $minimum = config(Monitoring::class)->healthDiskFreePercent;
        $detail  = sprintf('%.1f GB libres (%.0f%%)', $free / 1073741824, $percent);

        return match (true) {
            $percent < $minimum / 2 => [self::FAIL, $detail . ': casi sin espacio'],
            $percent < $minimum     => [self::WARN, $detail . ": menos del {$minimum}%"],
            default                 => [self::OK, $detail],
        };
    }

    /** @return array{0: string, 1: string} */
    private function search(): array
    {
        $config = config(Platform::class);
        if ($config->searchEngine !== 'meilisearch') {
            return [self::OK, 'motor database (FULLTEXT de MySQL)'];
        }

        $response = service('curlrequest', ['timeout' => 3, 'http_errors' => false])->get(rtrim($config->meilisearchUrl, '/') . '/health');

        return $response->getStatusCode() === 200 ? [self::OK, 'Meilisearch responde'] : [self::FAIL, 'Meilisearch respondió HTTP ' . $response->getStatusCode() . ' (la búsqueda cae al motor de base de datos)'];
    }

    /** @return array{0: string, 1: string} */
    private function antivirus(): array
    {
        $scanner = service('malwareScanner');
        if (! $scanner->isActive()) {
            return [self::OK, 'desactivado (platform.antivirusDriver = none)'];
        }

        return $scanner instanceof \App\Services\Antivirus\ClamAvScanner && ! $scanner->ping()
            ? [self::FAIL, 'clamd no responde: las subidas de archivos se rechazan mientras tanto']
            : [self::OK, 'clamd responde'];
    }

    /** @return array{0: string, 1: string} */
    private function realtime(): array
    {
        $config = config(Platform::class);
        if ($config->chatWsUrl === '') {
            return [self::OK, 'desactivado: el chat consulta cada pocos segundos'];
        }

        $address = preg_replace('#^tcp://#', '', $config->chatWsListen) ?? '';
        $socket  = @stream_socket_client('tcp://' . $address, $errno, $error, 2);
        if ($socket === false) {
            return [self::WARN, "el servidor WebSocket no responde en {$address}: el chat usa el respaldo de consultas periódicas"];
        }
        fclose($socket);

        return [self::OK, "servidor WebSocket escuchando en {$address}"];
    }

    // ------------------------------------------------------------------
    // Alertas: avisar al aparecer, repetir mientras dure, avisar al recuperarse
    // ------------------------------------------------------------------

    /** @param array<string, array{0: string, 1: string}> $checks */
    private function notify(array $checks, string $worst): void
    {
        $alerts = service('alerts');
        if (! $alerts->enabled()) {
            CLI::write('--notify: no hay destinos de alerta configurados (monitoring.sentryDsn, alertEmail o alertWebhook).', 'yellow');

            return;
        }

        $problems = array_filter($checks, static fn (array $c): bool => $c[0] !== self::OK);
        $names    = array_keys($problems);
        sort($names);
        $previous = cache('health_alert_state');
        $repeat   = config(Monitoring::class)->healthRepeatMinutes * 60;

        if ($problems !== []) {
            $changed = ! is_array($previous) || ($previous['names'] ?? []) !== $names;
            $due     = is_array($previous) && time() - (int) ($previous['at'] ?? 0) >= $repeat;

            if ($changed || $due) {
                $lines = [];
                foreach ($problems as $name => [$status, $detail]) {
                    $lines[] = ($status === self::FAIL ? '✘ ' : '▲ ') . $name . ': ' . $detail;
                }
                $alerts->notify('Salud del sistema: ' . ($worst === self::FAIL ? 'hay fallos' : 'hay avisos'), implode("\n", $lines), $worst === self::FAIL ? 'critical' : 'error');
                cache()->save('health_alert_state', ['names' => $names, 'at' => time()], 2592000);
            }

            return;
        }

        if (is_array($previous)) {
            $alerts->notify('Salud del sistema: recuperada', 'Todas las revisiones están en orden (antes con problemas en: ' . implode(', ', $previous['names'] ?? []) . ').', 'error');
            cache()->delete('health_alert_state');
        }
    }
}
