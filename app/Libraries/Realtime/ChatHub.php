<?php

declare(strict_types=1);

namespace App\Libraries\Realtime;

use App\Libraries\WebSocket\Connection;

/**
 * Lógica del servidor de tiempo real del chat, sin sockets: quién está conectado y a quién avisar.
 *
 * Protocolo (JSON por mensaje de texto):
 *   cliente → servidor   {"t":"auth","token":"…"}     primer mensaje, dentro de los primeros segundos
 *                        {"t":"ping"}                   latido (el navegador no puede mandar pings de protocolo)
 *   servidor → cliente   {"t":"ready"}                  autenticado
 *                        {"t":"pong"}
 *                        {"t":"msg","c":<conversación>,"id":<mensaje>}   hay un mensaje nuevo
 *
 * El aviso NO lleva el contenido del mensaje: el navegador lo pide por HTTP, donde ya existen la sesión, la
 * autorización y la presentación. Así el servidor de tiempo real no puede filtrar nada aunque se equivoque.
 */
final class ChatHub
{
    /** Código de cierre cuando falta o falla la autenticación (4000-4999: reservado a la aplicación). */
    public const CLOSE_UNAUTHORIZED = 4401;

    /** Código de cierre cuando el mismo usuario abre demasiadas conexiones (se cierra la más antigua). */
    public const CLOSE_REPLACED = 4409;

    /** @var array<int, array<int, Connection>> usuario => [id de conexión => conexión] */
    private array $byUser = [];

    /** @var array<string, int> pases ya usados: id => cuándo vence (no se aceptan dos veces) */
    private array $usedTokens = [];

    public function __construct(
        private readonly SocketToken $tokens,
        private readonly int $maxPerUser = 5,
        private readonly float $authSeconds = 5.0,
    ) {
    }

    public function onOpen(Connection $conn): void
    {
        $conn->data['user_id'] = null;
    }

    public function onMessage(Connection $conn, string $text): void
    {
        $message = json_decode($text, true);
        $type    = is_array($message) && is_string($message['t'] ?? null) ? $message['t'] : null;

        if ($type === null) {
            $conn->close(1008, 'Mensaje inválido.');

            return;
        }

        if ($conn->data['user_id'] === null) {
            if ($type === 'auth' && is_string($message['token'] ?? null)) {
                $this->authenticate($conn, $message['token']);
            } else {
                $conn->close(self::CLOSE_UNAUTHORIZED, 'No autenticado.');
            }

            return;
        }

        if ($type === 'ping') {
            $conn->send('{"t":"pong"}');
        }
    }

    public function onClose(Connection $conn): void
    {
        $userId = $conn->data['user_id'] ?? null;
        if ($userId === null) {
            return;
        }

        unset($this->byUser[$userId][$conn->id]);
        if (isset($this->byUser[$userId]) && $this->byUser[$userId] === []) {
            unset($this->byUser[$userId]);
        }
    }

    /**
     * Avisa a las conexiones de los usuarios dados que hay un mensaje nuevo en una conversación.
     *
     * @param list<int> $userIds
     *
     * @return int conexiones avisadas
     */
    public function publish(int $conversationId, int $messageId, array $userIds): int
    {
        $payload   = json_encode(['t' => 'msg', 'c' => $conversationId, 'id' => $messageId]);
        $delivered = 0;

        foreach (array_unique($userIds) as $userId) {
            foreach ($this->byUser[$userId] ?? [] as $conn) {
                if ($conn->send($payload)) {
                    $delivered++;
                }
            }
        }

        return $delivered;
    }

    /**
     * Mantenimiento periódico: corta a quien no se autentica a tiempo y olvida pases ya vencidos.
     *
     * @param list<Connection> $connections todas las conexiones abiertas del servidor
     */
    public function sweep(array $connections, ?float $now = null): void
    {
        $now ??= microtime(true);

        foreach ($connections as $conn) {
            if ($conn->isOpen() && $conn->data['user_id'] === null && $now - $conn->connectedAt > $this->authSeconds) {
                $conn->close(self::CLOSE_UNAUTHORIZED, 'Autenticación requerida.');
            }
        }

        foreach ($this->usedTokens as $jti => $expires) {
            if ($expires < time()) {
                unset($this->usedTokens[$jti]);
            }
        }
    }

    public function userCount(): int
    {
        return count($this->byUser);
    }

    public function connectionCount(): int
    {
        return array_sum(array_map('count', $this->byUser));
    }

    private function authenticate(Connection $conn, string $token): void
    {
        $claims = $this->tokens->verify($token);

        if ($claims === null || isset($this->usedTokens[$claims['jti']])) {
            $conn->send('{"t":"error","code":"auth"}');
            $conn->close(self::CLOSE_UNAUTHORIZED, 'Pase inválido.');

            return;
        }

        $this->usedTokens[$claims['jti']] = $claims['expires'];
        $userId                           = $claims['user_id'];

        // Un usuario con demasiadas pestañas: se cierra la conexión más antigua, no la nueva.
        $existing = $this->byUser[$userId] ?? [];
        while (count($existing) >= $this->maxPerUser) {
            $oldest = $existing[min(array_keys($existing))];
            unset($existing[$oldest->id], $this->byUser[$userId][$oldest->id]);
            $oldest->close(self::CLOSE_REPLACED, 'Demasiadas conexiones abiertas.');
        }

        $conn->data['user_id']            = $userId;
        $this->byUser[$userId][$conn->id] = $conn;
        $conn->send('{"t":"ready"}');
    }
}
