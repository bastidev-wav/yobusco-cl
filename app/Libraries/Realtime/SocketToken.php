<?php

declare(strict_types=1);

namespace App\Libraries\Realtime;

use Closure;
use Config\Encryption;

/**
 * Pase de corta vida para abrir el WebSocket del chat.
 *
 * El navegador lo pide por HTTP (con su sesión) y se lo presenta al servidor de tiempo real en el primer mensaje del
 * socket: así el servidor sabe quién es sin compartir sesión ni base de datos de sesiones, y la sesión nunca viaja por
 * el WebSocket. Es un HMAC-SHA256 con una clave derivada de la clave de cifrado de la app:
 *
 *   v1.<base64url(json {u: usuario, e: expira, j: id único})>.<base64url(firma)>
 *
 * Vale 60 s y se acepta UNA sola vez (el servidor recuerda los `j` usados), así que si alguien lo ve en un registro ya
 * no sirve. La clave se deriva con un contexto propio: el pase no se puede usar para nada más (ni al revés).
 */
final class SocketToken
{
    private const VERSION = 'v1';

    public function __construct(private readonly string $secret, private readonly ?Closure $clock = null)
    {
    }

    public static function make(): self
    {
        return new self(hash_hmac('sha256', 'yobusco.chat-socket.v1', (string) config(Encryption::class)->key));
    }

    public function issue(int $userId, int $ttlSeconds = 60): string
    {
        $body = self::encode((string) json_encode(['u' => $userId, 'e' => $this->now() + $ttlSeconds, 'j' => bin2hex(random_bytes(8))]));

        return self::VERSION . '.' . $body . '.' . self::encode(hash_hmac('sha256', self::VERSION . '.' . $body, $this->secret, true));
    }

    /**
     * @return array{user_id: int, expires: int, jti: string}|null null si es inválido, está alterado o venció
     */
    public function verify(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3 || $parts[0] !== self::VERSION || strlen($token) > 512) {
            return null;
        }

        $expected = self::encode(hash_hmac('sha256', self::VERSION . '.' . $parts[1], $this->secret, true));
        if (! hash_equals($expected, $parts[2])) {
            return null;
        }

        $payload = json_decode((string) self::decode($parts[1]), true);
        if (! is_array($payload) || ! is_int($payload['u'] ?? null) || ! is_int($payload['e'] ?? null) || ! is_string($payload['j'] ?? null)) {
            return null;
        }

        if ($payload['e'] < $this->now() || $payload['u'] < 1) {
            return null;
        }

        return ['user_id' => $payload['u'], 'expires' => $payload['e'], 'jti' => $payload['j']];
    }

    private function now(): int
    {
        return $this->clock !== null ? (int) ($this->clock)() : time();
    }

    private static function encode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function decode(string $text): string|false
    {
        return base64_decode(strtr($text, '-_', '+/'), true);
    }
}
