<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\User;
use App\Jobs\DeliverWebhookJob;
use App\Libraries\Text;
use App\Models\WebhookDeliveryModel;
use App\Models\WebhookEndpointModel;
use RuntimeException;
use Throwable;

/**
 * Webhooks salientes: avisan a un sistema del cliente (CRM, ERP, inmobiliaria…) cuando pasa algo en su cuenta.
 *
 * Cada entrega es un POST JSON firmado:
 *   X-YoBusco-Signature: t=<unix>,v1=<HMAC-SHA256(secreto, "<t>.<cuerpo>")>
 *   X-YoBusco-Event: listing.published · X-YoBusco-Delivery: <uuid del evento, idéntico en los reintentos>
 * El receptor debe verificar la firma, rechazar marcas de tiempo antiguas (>5 min) y responder 2xx rápido.
 *
 * Seguridad (SSRF): solo se llama a direcciones públicas. La URL se valida al registrarla y el nombre se resuelve de
 * nuevo en cada envío, fijando la conexión a la IP validada (evita DNS rebinding); no se siguen redirecciones.
 */
class WebhookService
{
    public const EVENTS = [
        'listing.published' => 'Una de tus publicaciones se publicó',
        'listing.rejected'  => 'Una de tus publicaciones fue rechazada',
        'quote.received'    => 'Recibiste una cotización',
        'message.received'  => 'Recibiste un mensaje',
        'lead.matched'      => 'Una solicitud coincide con tus ofertas',
    ];

    public const MAX_ENDPOINTS = 5;

    /** Fallos consecutivos tras los cuales el destino se desactiva solo. */
    public const DISABLE_AFTER = 15;

    /** @var (callable(string): list<string>)|null resolvedor DNS (los tests inyectan uno) */
    private $resolver;

    /** @param (callable(string): list<string>)|null $resolver devuelve las IPv4 de un nombre */
    public function __construct(?callable $resolver = null)
    {
        $this->resolver = $resolver;
    }

    public function canUse(int $userId): bool
    {
        return service('featureGate')->flag($userId, 'api_access');
    }

    // ------------------------------------------------------------------
    // Gestión de destinos
    // ------------------------------------------------------------------

    /**
     * @param list<string> $events
     *
     * @return array{ok: bool, error?: string, id?: int, secret?: string}
     */
    public function register(User $user, string $url, array $events): array
    {
        if (! $this->canUse($user->id)) {
            return ['ok' => false, 'error' => 'Tu plan no incluye integraciones.'];
        }

        if (count($this->endpointsFor($user->id)) >= self::MAX_ENDPOINTS) {
            return ['ok' => false, 'error' => 'Llegaste al máximo de ' . self::MAX_ENDPOINTS . ' destinos.'];
        }

        $url   = trim($url);
        $error = $this->validateUrl($url);
        if ($error !== null) {
            return ['ok' => false, 'error' => $error];
        }

        $events = array_values(array_intersect(array_keys(self::EVENTS), $events));
        if ($events === []) {
            return ['ok' => false, 'error' => 'Elige al menos un evento.'];
        }

        $secret = 'whsec_' . bin2hex(random_bytes(24));
        $id     = model(WebhookEndpointModel::class)->insert([
            'user_id' => $user->id, 'url' => $url, 'secret_encrypted' => $this->encrypt($secret), 'events' => $events, 'is_active' => 1,
        ], true);

        service('audit')->log('webhook_endpoint_created', 'webhook_endpoint', (int) $id, [], ['url' => $url, 'events' => $events], [], $user->id);

        return ['ok' => true, 'id' => (int) $id, 'secret' => $secret];
    }

    /** @return list<array<string, mixed>> */
    public function endpointsFor(int $userId): array
    {
        return model(WebhookEndpointModel::class)->where('user_id', $userId)->orderBy('id', 'DESC')->findAll();
    }

    public function delete(int $userId, int $endpointId): bool
    {
        $model = model(WebhookEndpointModel::class);
        if ($model->where(['id' => $endpointId, 'user_id' => $userId])->first() === null) {
            return false;
        }

        $model->delete($endpointId);
        service('audit')->log('webhook_endpoint_deleted', 'webhook_endpoint', $endpointId, [], [], [], $userId);

        return true;
    }

    /** Reactiva un destino que se desactivó solo por fallos (vuelve a validar la URL). */
    public function reactivate(int $userId, int $endpointId): array
    {
        $model = model(WebhookEndpointModel::class);
        $row   = $model->where(['id' => $endpointId, 'user_id' => $userId])->first();
        if ($row === null) {
            return ['ok' => false, 'error' => 'Destino no encontrado.'];
        }

        $error = $this->validateUrl((string) $row['url']);
        if ($error !== null) {
            return ['ok' => false, 'error' => $error];
        }

        $model->update($endpointId, ['is_active' => 1, 'consecutive_failures' => 0, 'disabled_at' => null]);

        return ['ok' => true];
    }

    /** Genera un secreto nuevo (el anterior deja de servir). Se muestra una sola vez. */
    public function rotateSecret(int $userId, int $endpointId): ?string
    {
        $model = model(WebhookEndpointModel::class);
        if ($model->where(['id' => $endpointId, 'user_id' => $userId])->first() === null) {
            return null;
        }

        $secret = 'whsec_' . bin2hex(random_bytes(24));
        $model->update($endpointId, ['secret_encrypted' => $this->encrypt($secret)]);
        service('audit')->log('webhook_secret_rotated', 'webhook_endpoint', $endpointId, [], [], [], $userId);

        return $secret;
    }

    /** @return list<array<string, mixed>> */
    public function deliveriesFor(int $userId, int $endpointId, int $limit = 15): array
    {
        if (model(WebhookEndpointModel::class)->where(['id' => $endpointId, 'user_id' => $userId])->first() === null) {
            return [];
        }

        return model(WebhookDeliveryModel::class)->select('id, event, status, attempts, response_status, response_excerpt, delivered_at, created_at')
            ->where('endpoint_id', $endpointId)->orderBy('id', 'DESC')->findAll($limit);
    }

    // ------------------------------------------------------------------
    // Envío
    // ------------------------------------------------------------------

    /**
     * Encola el evento para cada destino activo del usuario que lo tenga suscrito. Nunca lanza excepciones: un
     * problema con webhooks no debe afectar la operación que los origina.
     *
     * @param array<string, mixed> $data
     * @param int|null             $onlyEndpointId limita el envío a un destino (pruebas)
     *
     * @return int entregas creadas
     */
    public function dispatch(int $userId, string $event, array $data, ?int $onlyEndpointId = null): int
    {
        try {
            if (! isset(self::EVENTS[$event]) && $event !== 'ping') {
                return 0;
            }

            $created = 0;
            foreach (model(WebhookEndpointModel::class)->where(['user_id' => $userId, 'is_active' => 1])->findAll() as $endpoint) {
                if ($onlyEndpointId !== null && (int) $endpoint['id'] !== $onlyEndpointId) {
                    continue;
                }
                if ($event !== 'ping' && ! in_array($event, (array) $endpoint['events'], true)) {
                    continue;
                }

                $uuid = Text::uuid();
                $id   = model(WebhookDeliveryModel::class)->insert([
                    'endpoint_id' => $endpoint['id'], 'event_uuid' => $uuid, 'event' => $event, 'status' => 'pending', 'attempts' => 0,
                    'payload' => json_encode(['id' => $uuid, 'type' => $event, 'created_at' => gmdate('c'), 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ], true);

                service('queue')->dispatch(DeliverWebhookJob::class, ['delivery_id' => (int) $id], 'webhooks');
                $created++;
            }

            return $created;
        } catch (Throwable $e) {
            log_message('error', 'No se pudo encolar el webhook ' . $event . ': ' . $e->getMessage());

            return 0;
        }
    }

    /**
     * Entrega un evento (la llama el job). Lanza excepción si hay que reintentar.
     */
    public function deliver(int $deliveryId): void
    {
        $deliveries = model(WebhookDeliveryModel::class);
        $delivery   = $deliveries->find($deliveryId);
        if ($delivery === null || $delivery['status'] !== 'pending') {
            return;
        }

        $endpoint = model(WebhookEndpointModel::class)->find((int) $delivery['endpoint_id']);
        if ($endpoint === null || (int) $endpoint['is_active'] !== 1) {
            $deliveries->update($deliveryId, ['status' => 'failed', 'response_excerpt' => 'El destino fue eliminado o desactivado.']);

            return;
        }

        $parts = parse_url((string) $endpoint['url']);
        $host  = (string) ($parts['host'] ?? '');
        $ip    = $this->publicIp($host);
        if ($ip === null) {
            $deliveries->update($deliveryId, ['status' => 'failed', 'response_excerpt' => 'La URL ya no resuelve a una dirección pública.']);
            $this->recordOutcome($endpoint, null);

            return;
        }

        $port      = (int) ($parts['port'] ?? (($parts['scheme'] ?? 'https') === 'https' ? 443 : 80));
        $timestamp = time();
        $body      = (string) $delivery['payload'];
        $secret    = (string) $this->decrypt((string) $endpoint['secret_encrypted']);

        $client = service('pinnedHttp', ['timeout' => 10, 'connect_timeout' => 5, 'http_errors' => false, 'allow_redirects' => false]);

        $status  = null;
        $excerpt = null;
        try {
            $response = $client->post((string) $endpoint['url'], [
                'body'    => $body,
                'allow_redirects' => false,   // una redirección podría llevar a una dirección interna
                'timeout' => 10, 'connect_timeout' => 5, 'http_errors' => false,
                'headers' => [
                    'Content-Type' => 'application/json', 'User-Agent' => 'YoBusco-Webhooks/1.0',
                    'X-YoBusco-Event' => $delivery['event'], 'X-YoBusco-Delivery' => $delivery['event_uuid'],
                    'X-YoBusco-Signature' => 't=' . $timestamp . ',v1=' . self::signature($secret, $timestamp, $body),
                ],
                // Conecta a la IP ya validada (no se vuelve a resolver el nombre: sin DNS rebinding).
                'resolve' => ["{$host}:{$port}:{$ip}"],
            ]);
            $status  = (int) $response->getStatusCode();
            $excerpt = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string) $response->getBody())) ?? ''), 0, 255);
        } catch (Throwable $e) {
            $excerpt = mb_substr('No se pudo conectar: ' . $e->getMessage(), 0, 255);
        }

        $attempts = (int) $delivery['attempts'] + 1;

        if ($status !== null && $status >= 200 && $status < 300) {
            $deliveries->update($deliveryId, ['status' => 'delivered', 'attempts' => $attempts, 'response_status' => $status, 'response_excerpt' => $excerpt, 'delivered_at' => now_db()]);
            $this->recordOutcome($endpoint, $status);

            return;
        }

        // Con el driver de cola "sync" no hay reintentos: el primer fallo es definitivo.
        $final = $attempts >= (int) platform()->queueMaxAttempts || platform()->queueDriver === 'sync';
        $deliveries->update($deliveryId, ['status' => $final ? 'failed' : 'pending', 'attempts' => $attempts, 'response_status' => $status, 'response_excerpt' => $excerpt]);
        $this->recordOutcome($endpoint, $status ?? 0);

        throw new RuntimeException("Webhook {$deliveryId} a {$host}: " . ($status === null ? 'sin respuesta' : "HTTP {$status}"));
    }

    /** Firma de una entrega: HMAC-SHA256 de "<timestamp>.<cuerpo>" con el secreto del destino. */
    public static function signature(string $secret, int $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    }

    // ------------------------------------------------------------------
    // URL segura (anti SSRF)
    // ------------------------------------------------------------------

    /** @return string|null mensaje de error, o null si la URL es válida */
    public function validateUrl(string $url): ?string
    {
        if ($url === '' || mb_strlen($url) > 500) {
            return 'Ingresa la URL de tu servidor (máximo 500 caracteres).';
        }

        $parts = parse_url($url);
        if ($parts === false || empty($parts['host']) || empty($parts['scheme'])) {
            return 'La URL no es válida.';
        }

        $scheme = strtolower($parts['scheme']);
        if ($scheme !== 'https' && ! ($scheme === 'http' && ENVIRONMENT !== 'production')) {
            return 'La URL debe usar https://.';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'La URL no puede incluir usuario ni contraseña.';
        }

        if (isset($parts['port']) && ($parts['port'] < 1 || $parts['port'] > 65535)) {
            return 'El puerto no es válido.';
        }

        if ($this->publicIp((string) $parts['host']) === null) {
            return 'La URL debe apuntar a un servidor público de Internet (no a direcciones internas ni a nombres que no existan).';
        }

        return null;
    }

    /** Primera IPv4 pública a la que resuelve el nombre, o null si no hay o alguna es privada/reservada. */
    private function publicIp(string $host): ?string
    {
        $host = trim($host, '[]');
        if ($host === '') {
            return null;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($this->resolver !== null ? ($this->resolver)($host) : $this->dns($host));

        $first = null;
        foreach ($ips as $ip) {
            // Si CUALQUIER respuesta es interna se rechaza (un atacante puede mezclar IPs públicas e internas).
            if (! $this->isPublicIpv4($ip)) {
                return null;
            }
            $first ??= $ip;
        }

        return $first;
    }

    /**
     * IPv4 de Internet público. Además de los rangos privados y reservados de PHP se excluyen CGNAT, documentación,
     * pruebas de red y multicast.
     */
    private function isPublicIpv4(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        $long = ip2long($ip);
        foreach (['100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/3'] as $range) {
            [$base, $bits] = explode('/', $range);
            $mask          = -1 << (32 - (int) $bits);
            if (($long & $mask) === (ip2long($base) & $mask)) {
                return false;
            }
        }

        return true;
    }
    /** @return list<string> */
    private function dns(string $host): array
    {
        $ips = @gethostbynamel($host);

        return is_array($ips) ? $ips : [];
    }

    // ------------------------------------------------------------------

    /** @param array<string, mixed> $endpoint */
    private function recordOutcome(array $endpoint, ?int $status): void
    {
        $model = model(WebhookEndpointModel::class);
        $ok    = $status !== null && $status >= 200 && $status < 300;

        if ($ok) {
            $model->update((int) $endpoint['id'], ['consecutive_failures' => 0, 'last_status' => $status, 'last_delivery_at' => now_db()]);

            return;
        }

        $failures = (int) $endpoint['consecutive_failures'] + 1;
        $update   = ['consecutive_failures' => $failures, 'last_status' => $status ?? 0, 'last_delivery_at' => now_db()];

        if ($failures >= self::DISABLE_AFTER) {
            $update += ['is_active' => 0, 'disabled_at' => now_db()];
            service('notifications')->notify((int) $endpoint['user_id'], 'security', [
                'title' => 'Desactivamos un webhook por fallos repetidos',
                'body'  => 'Tu servidor no respondió correctamente a ' . self::DISABLE_AFTER . ' envíos seguidos (' . $endpoint['url'] . '). Arréglalo y vuelve a activarlo.',
                'url'   => site_url('cuenta/api'),
            ]);
        }

        $model->update((int) $endpoint['id'], $update);
    }

    private function encrypt(string $secret): string
    {
        return base64_encode(service('encrypter')->encrypt($secret));
    }

    private function decrypt(string $stored): ?string
    {
        $raw = base64_decode($stored, true);

        return $raw === false ? null : service('encrypter')->decrypt($raw);
    }
}
