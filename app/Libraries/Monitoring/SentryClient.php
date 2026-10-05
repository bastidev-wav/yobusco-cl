<?php

declare(strict_types=1);

namespace App\Libraries\Monitoring;

/**
 * Cliente mínimo del protocolo de ingesta de Sentry (envelope), sin SDK. Funciona con Sentry, GlitchTip y Bugsink.
 *
 * DSN: `https://CLAVE_PUBLICA@host[:puerto][/prefijo]/ID_PROYECTO`. Solo se necesita la clave pública.
 */
final class SentryClient
{
    private const SENTRY_LEVELS = ['error' => 'error', 'critical' => 'fatal', 'alert' => 'fatal', 'emergency' => 'fatal'];

    private readonly string $publicKey;
    private readonly string $endpoint;

    /** @throws \InvalidArgumentException si el DSN no es válido */
    public function __construct(private readonly string $dsn, private readonly int $timeout = 4)
    {
        $parts = parse_url($dsn);
        $path  = is_array($parts) ? trim((string) ($parts['path'] ?? ''), '/') : '';

        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host']) || empty($parts['user']) || $path === '') {
            throw new \InvalidArgumentException('monitoring.sentryDsn no es un DSN válido (formato: https://CLAVE@host/ID_PROYECTO).');
        }

        $segments        = explode('/', $path);
        $project         = array_pop($segments);
        $prefix          = $segments === [] ? '' : '/' . implode('/', $segments);
        $this->publicKey = (string) $parts['user'];
        $this->endpoint  = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . $prefix . '/api/' . $project . '/envelope/';
    }

    public function endpoint(): string
    {
        return $this->endpoint;
    }

    /**
     * Evento con los datos de una alerta.
     *
     * @param array{level: string, message: string, fingerprint: string, release: string, environment: string, context: array<string, string>} $alert
     *
     * @return array<string, mixed>
     */
    public function event(array $alert): array
    {
        $context = $alert['context'];
        $event   = [
            'event_id'    => bin2hex(random_bytes(16)),
            'timestamp'   => microtime(true),
            'platform'    => 'php',
            'level'       => self::SENTRY_LEVELS[$alert['level']] ?? 'error',
            'logger'      => 'yobusco',
            'server_name' => (string) gethostname(),
            'release'     => $alert['release'],
            'environment' => $alert['environment'],
            'message'     => ['formatted' => $alert['message']],
            'fingerprint' => [$alert['fingerprint']],
            'tags'        => ['log_level' => $alert['level'], 'php' => PHP_VERSION, 'sapi' => PHP_SAPI],
        ];

        if (isset($context['method'], $context['path'])) {
            $event['request'] = ['method' => $context['method'], 'url' => $context['path']];
        }
        if (isset($context['user_id'])) {
            $event['user'] = ['id' => $context['user_id']];
        }

        return $event;
    }

    /**
     * @param array<string, mixed> $event
     *
     * @throws \RuntimeException si Sentry no acepta el evento
     */
    public function send(array $event): void
    {
        $body = json_encode(['event_id' => $event['event_id'], 'sent_at' => gmdate('Y-m-d\TH:i:s\Z'), 'dsn' => $this->dsn], JSON_UNESCAPED_SLASHES)
            . "\n" . json_encode(['type' => 'event']) . "\n"
            . json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";

        $response = service('curlrequest', ['timeout' => $this->timeout, 'http_errors' => false])->post($this->endpoint, [
            'headers' => [
                'Content-Type' => 'application/x-sentry-envelope',
                'X-Sentry-Auth' => 'Sentry sentry_version=7, sentry_client=yobusco/1.0, sentry_key=' . $this->publicKey,
            ],
            'body' => $body,
        ]);

        if ((int) $response->getStatusCode() !== 200) {
            throw new \RuntimeException('Sentry respondió HTTP ' . $response->getStatusCode());
        }
    }
}
