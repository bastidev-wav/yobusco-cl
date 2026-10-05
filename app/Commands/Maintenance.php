<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

/**
 * Tareas periódicas del sistema. Programar con cron cada 10-15 minutos:
 *
 *   *\/10 * * * *  php /ruta/al/proyecto/spark app:maintenance
 *
 * Cada tarea es independiente: si una falla se registra y se continúa con las demás.
 */
class Maintenance extends BaseCommand
{
    protected $group       = 'YoBusco';
    protected $name        = 'app:maintenance';
    protected $description = 'Vence publicaciones/cotizaciones/promociones/anuncios, procesa suscripciones, elimina cuentas vencidas y limpia datos temporales.';
    protected $usage       = 'app:maintenance [--only=tarea]';
    protected $options     = ['--only' => 'Ejecuta solo una tarea: expire, renewals, subscriptions, billing, deletions, cleanup.'];

    public function run(array $params): int
    {
        $only  = CLI::getOption('only');
        $tasks = [
            'expire'        => ['Vencimientos (publicaciones, cotizaciones, promociones y anuncios)', fn (): string => $this->expire()],
            'renewals'      => ['Cobro de renovaciones automáticas', fn (): string => $this->renewals()],
            'subscriptions' => ['Suscripciones (avisos de renovación, pagos atrasados y expiración)', fn (): string => $this->subscriptions()],
            'billing'       => ['Documentos tributarios faltantes', fn (): string => service('taxDocuments')->backfill() . ' documentos creados'],
            'deletions'     => ['Cuentas con eliminación programada', fn (): string => $this->deletions()],
            'cleanup'       => ['Limpieza de datos temporales', fn (): string => $this->cleanup()],
        ];

        $failed = 0;
        foreach ($tasks as $key => [$label, $run]) {
            if (is_string($only) && $only !== $key) {
                continue;
            }

            try {
                CLI::write('· ' . $label . ': ' . $run());
            } catch (Throwable $e) {
                $failed++;
                log_message('error', "app:maintenance [{$key}] falló: " . $e->getMessage());
                CLI::error('· ' . $label . ': ERROR · ' . $e->getMessage());
            }
        }

        // Latido: app:health-check avisa si el cron deja de ejecutar la mantención.
        if (! is_string($only)) {
            cache()->save('maintenance_last_run', time(), 2592000);
        }

        return $failed === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }

    private function expire(): string
    {
        $listings   = service('listings')->expireDue();
        $quotes     = service('quotes')->expireDue();
        $promotions = service('promotions')->expireDue();
        $ads        = service('ads')->endExpired();

        return "{$listings} publicaciones, {$quotes} cotizaciones, {$promotions} promociones, {$ads} anuncios";
    }

    private function renewals(): string
    {
        $r = service('billing')->renewDue();

        return "{$r['charged']} cobradas, {$r['failed']} rechazadas, {$r['errors']} con error, {$r['skipped']} omitidas";
    }

    private function subscriptions(): string
    {
        $r = service('plans')->processRenewals();

        return "{$r['reminded']} avisos, {$r['past_due']} atrasadas, {$r['expired']} expiradas";
    }

    private function deletions(): string
    {
        return service('users')->purgeExpiredDeletions() . ' cuentas anonimizadas';
    }

    /** Elimina registros técnicos que no deben crecer sin límite. */
    private function cleanup(): string
    {
        $db    = db_connect();
        $stats = [];

        $stats['intentos de login'] = $db->table('login_attempts')->where('created_at <', now_db(-30 * 86400))->delete() ? $db->affectedRows() : 0;
        $stats['tokens recordados'] = $db->table('remember_tokens')->where('expires_at <', now_db())->delete() ? $db->affectedRows() : 0;
        $stats['verificaciones vencidas'] = $db->table('user_verifications')->whereIn('type', ['email', 'phone', 'password_reset'])->where('status', 'pending')->where('expires_at <', now_db(-7 * 86400))->delete() ? $db->affectedRows() : 0;
        $stats['trabajos terminados'] = $db->table('jobs')->where('status', 'done')->where('finished_at <', now_db(-7 * 86400))->delete() ? $db->affectedRows() : 0;
        $stats['eventos de analítica'] = $db->table('analytics_events')->where('created_at <', now_db(-400 * 86400))->delete() ? $db->affectedRows() : 0;

        return implode(', ', array_map(static fn (string $k, int $v): string => "{$v} {$k}", array_keys($stats), $stats));
    }
}
