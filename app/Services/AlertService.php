<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\Monitoring\Scrubber;
use App\Libraries\Monitoring\SentryClient;
use Config\Monitoring;
use Throwable;

/**
 * Alertas de errores en producción hacia Sentry (o compatible), correo y/o un webhook (Slack, Mattermost, Discord, Teams).
 *
 * Lo alimenta AlertLogHandler con cada `log_message('error'|'critical'|…)`. Garantías:
 *  - Nunca rompe la aplicación: cualquier fallo al alertar se traga (queda en el log como `warning`, que no alerta).
 *  - No se alerta a sí mismo: si enviar una alerta genera un error, no entra en un bucle.
 *  - Una misma alerta (texto sin números) no se repite dentro de `dedupeMinutes`, y hay un tope por hora.
 *  - En peticiones web el envío ocurre DESPUÉS de entregar la respuesta (PHP-FPM) para no demorar al usuario.
 *  - Los textos se depuran antes de salir (Scrubber): sin correos, RUT, teléfonos, tarjetas ni tokens.
 *
 * Ver docs/OPERACION.md §8.
 */
class AlertService
{
    private const RANK = ['error' => 1, 'critical' => 2, 'alert' => 3, 'emergency' => 4];

    private static bool $busy = false;

    /** @var list<array{level: string, message: string, fingerprint: string, release: string, environment: string, context: array<string, string>}> */
    private array $deferred = [];
    private bool $shutdownRegistered = false;

    public function __construct(private readonly ?Monitoring $config = null)
    {
    }

    /** ¿Hay algún destino configurado? */
    public function enabled(): bool
    {
        $c = $this->config();

        return $c->sentryDsn !== '' || $c->alertEmail !== '' || $c->alertWebhook !== '';
    }

    /** Punto de entrada del manejador de logs. Nunca lanza. */
    public function capture(string $level, string $message): void
    {
        if (self::$busy || ! $this->enabled() || (self::RANK[$level] ?? 0) < $this->minRank()) {
            return;
        }

        self::$busy = true;

        try {
            $text = Scrubber::clean($message);
            if ($this->ignored($text)) {
                return;
            }

            $fingerprint = $this->fingerprint($text);
            $repeated    = $this->throttle($fingerprint);
            if ($repeated === null) {
                return;
            }

            $alert = [
                'level' => $level, 'fingerprint' => $fingerprint, 'release' => $this->release(), 'environment' => $this->environment(),
                'message' => $text . ($repeated > 0 ? "\n\n(+{$repeated} repeticiones desde el último aviso)" : ''),
                'context' => $this->context(),
            ];

            if (PHP_SAPI === 'cli') {
                $this->dispatch($alert);
            } else {
                $this->defer($alert);
            }
        } catch (Throwable $e) {
            $this->swallow($e);
        } finally {
            self::$busy = false;
        }
    }

    /**
     * Envía una alerta ahora a todos los destinos (sin deduplicar: quien llama decide), para avisos de salud y
     * pruebas. Devuelve el resultado de cada destino: `['sentry' => 'ok', 'correo' => 'ok', 'webhook' => 'HTTP 404']`.
     *
     * @return array<string, string>
     */
    public function notify(string $title, string $message, string $level = 'error'): array
    {
        self::$busy = true;

        try {
            return $this->dispatch([
                'level' => $level, 'fingerprint' => $this->fingerprint($title), 'release' => $this->release(), 'environment' => $this->environment(),
                'message' => $title . "\n\n" . Scrubber::clean($message), 'context' => [],
            ]);
        } finally {
            self::$busy = false;
        }
    }

    // ------------------------------------------------------------------
    // Decisión: ignorar, agrupar, limitar
    // ------------------------------------------------------------------

    private function minRank(): int
    {
        return self::RANK[strtolower($this->config()->minLevel)] ?? 1;
    }

    private function ignored(string $text): bool
    {
        foreach (array_filter(array_map('trim', explode('|', $this->config()->ignore))) as $needle) {
            if (mb_stripos($text, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /** Agrupa los mensajes que solo difieren en números o identificadores (Job #12, usuario 40…). */
    public function fingerprint(string $text): string
    {
        $line = trim(strtok($text, "\n") ?: $text);
        $line = preg_replace(['/\b[0-9a-f]{8,}\b/i', '/\d+/', '/\s+/'], ['*', '#', ' '], $line) ?? $line;

        return mb_substr($line, 0, 200);
    }

    /**
     * @return int|null null = no alertar (repetida o tope por hora); n = alertar, con n repeticiones suprimidas desde el último aviso
     */
    private function throttle(string $fingerprint): ?int
    {
        $c      = $this->config();
        $cache  = cache();
        $key    = 'alerts_fp_' . substr(sha1($fingerprint), 0, 24);
        $window = max($c->dedupeMinutes, 1) * 60;

        if ((int) $cache->get($key) > time()) {
            $cache->save($key . '_n', (int) $cache->get($key . '_n') + 1, 86400);

            return null;
        }

        $hourKey = 'alerts_hour_' . date('YmdH');
        $count   = (int) $cache->get($hourKey) + 1;
        $cache->save($hourKey, $count, 3600);
        if ($count > max($c->maxPerHour, 1)) {
            return null;
        }

        $cache->save($key, time() + $window, $window);
        $repeated = (int) $cache->get($key . '_n');
        $cache->delete($key . '_n');

        return $repeated;
    }

    // ------------------------------------------------------------------
    // Envío
    // ------------------------------------------------------------------

    /** @param array{level: string, message: string, fingerprint: string, release: string, environment: string, context: array<string, string>} $alert */
    private function defer(array $alert): void
    {
        $this->deferred[] = $alert;

        if (! $this->shutdownRegistered) {
            $this->shutdownRegistered = true;
            register_shutdown_function(function (): void {
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();   // el usuario ya recibió su respuesta; lo que sigue no lo demora
                }
                self::$busy = true;
                try {
                    foreach ($this->deferred as $alert) {
                        $this->dispatch($alert);
                    }
                } catch (Throwable $e) {
                    $this->swallow($e);
                }
                $this->deferred = [];
                self::$busy     = false;
            });
        }
    }

    /**
     * @param array{level: string, message: string, fingerprint: string, release: string, environment: string, context: array<string, string>} $alert
     *
     * @return array<string, string> resultado por destino
     */
    private function dispatch(array $alert): array
    {
        $c       = $this->config();
        $results = [];

        if ($c->sentryDsn !== '') {
            $results['sentry'] = $this->attempt(function () use ($c, $alert): void {
                $client = new SentryClient($c->sentryDsn, $c->timeout);
                $client->send($client->event($alert));
            });
        }

        $title = $this->title($alert);
        if ($c->alertEmail !== '') {
            $results['correo'] = $this->attempt(function () use ($c, $alert, $title): void {
                foreach (array_filter(array_map('trim', explode(',', $c->alertEmail))) as $to) {
                    service('mail')->send($to, 'ops_alert', [
                        'name' => 'equipo', 'url' => rtrim(base_url(), '/') . '/admin',
                        'title' => $title, 'message' => $alert['message'], 'environment' => $alert['environment'],
                        'context' => $alert['context'], 'level' => $alert['level'],
                    ], $title, false);
                }
            });
        }

        if ($c->alertWebhook !== '') {
            $results['webhook'] = $this->attempt(function () use ($c, $alert, $title): void {
                if (! str_starts_with($c->alertWebhook, 'https://')) {
                    throw new \RuntimeException('monitoring.alertWebhook debe empezar con https://');
                }
                $text     = $title . "\n" . mb_substr($alert['message'], 0, 1500);
                $response = service('curlrequest', ['timeout' => $c->timeout, 'http_errors' => false])->post($c->alertWebhook, [
                    'headers' => ['Content-Type' => 'application/json'],
                    'body'    => json_encode(['text' => $text, 'content' => $text], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
                if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
                    throw new \RuntimeException('HTTP ' . $response->getStatusCode());
                }
            });
        }

        return $results;
    }

    /** @param callable(): void $send */
    private function attempt(callable $send): string
    {
        try {
            $send();

            return 'ok';
        } catch (Throwable $e) {
            $this->swallow($e);

            return $e->getMessage();
        }
    }

    /** Un fallo al alertar no debe romper nada ni alertar de nuevo: queda como `warning` (que no dispara alertas). */
    private function swallow(Throwable $e): void
    {
        try {
            log_message('warning', 'No se pudo enviar una alerta: ' . $e->getMessage());
        } catch (Throwable) {
        }
    }

    /** @param array{level: string, environment: string, message: string} $alert */
    private function title(array $alert): string
    {
        $first = trim(strtok($alert['message'], "\n") ?: '');

        return sprintf('[YoBusco · %s] %s: %s', $alert['environment'], strtoupper($alert['level']), mb_substr($first, 0, 100));
    }

    /** @return array<string, string> método, ruta (sin parámetros) e id del usuario, si los hay */
    private function context(): array
    {
        if (PHP_SAPI === 'cli') {
            return [];
        }

        $context = [];

        try {
            $request = service('request');
            if ($request instanceof \CodeIgniter\HTTP\IncomingRequest) {
                $context = ['method' => strtoupper($request->getMethod()), 'path' => '/' . ltrim($request->getUri()->getPath(), '/')];
            }
            $userId = session()->get('user_id');
            if (is_numeric($userId)) {
                $context['user_id'] = (string) (int) $userId;
            }
        } catch (Throwable) {
        }

        return $context;
    }

    private function release(): string
    {
        return $this->config()->release !== '' ? $this->config()->release : 'yobusco';
    }

    private function environment(): string
    {
        return $this->config()->environment !== '' ? $this->config()->environment : ENVIRONMENT;
    }

    private function config(): Monitoring
    {
        return $this->config ?? config(Monitoring::class);
    }
}
