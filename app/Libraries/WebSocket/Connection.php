<?php

declare(strict_types=1);

namespace App\Libraries\WebSocket;

/**
 * Una conexión de cliente. Las escrituras no bloquean: se encolan en `$out` y el servidor las vacía cuando el socket
 * puede recibir. Si un cliente lento acumula demasiado, se le corta (no puede hacer crecer la memoria del servidor).
 */
final class Connection
{
    public const HANDSHAKE = 0;
    public const OPEN      = 1;
    public const CLOSING   = 2;
    public const CLOSED    = 3;

    public int $state = self::HANDSHAKE;

    /** Bytes recibidos y aún no procesados. */
    public string $in = '';

    /** Bytes pendientes de enviar. */
    public string $out = '';

    public float $connectedAt;
    public float $lastActivity;
    public ?float $closingSince = null;

    /** El servidor debe cortar esta conexión de inmediato (cliente lento, etc.). */
    public bool $dropNow = false;

    /** Cortar el socket en cuanto se vacíe lo pendiente (respuestas HTTP de rechazo, cierre ya confirmado por el cliente). */
    public bool $dropWhenFlushed = false;

    /** Se avisó a la aplicación de que la conexión se abrió (para avisar una sola vez del cierre). */
    public bool $announced = false;

    /** Datos de la aplicación (usuario autenticado, etc.). @var array<string, mixed> */
    public array $data = [];

    public ?string $fragments = null;

    /** @var list<float> instantes de las últimas tramas recibidas (límite de velocidad) */
    public array $recentFrames = [];

    /**
     * @param resource $socket
     */
    public function __construct(public readonly int $id, public $socket, public string $ip, private readonly int $maxOutputBytes = 65536)
    {
        $this->connectedAt = $this->lastActivity = microtime(true);
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    /** Encola un mensaje de texto. Devuelve false si la conexión no puede recibirlo. */
    public function send(string $text): bool
    {
        if ($this->state !== self::OPEN || $this->dropNow) {
            return false;
        }

        $this->out .= Rfc6455::encode($text);
        if (strlen($this->out) > $this->maxOutputBytes) {
            $this->dropNow = true;

            return false;
        }

        return true;
    }

    /** Inicia el cierre ordenado: se envía la trama de cierre y el servidor corta el socket al vaciarla. */
    public function close(int $code = 1000, string $reason = ''): void
    {
        if ($this->state === self::CLOSING || $this->state === self::CLOSED) {
            return;
        }

        $this->out .= Rfc6455::closeFrame($code, $reason);
        $this->state        = self::CLOSING;
        $this->closingSince = microtime(true);
        $this->in           = '';
    }

    /** Vacía y entrega lo encolado (lo usan el servidor y las pruebas). */
    public function takeOutput(): string
    {
        $out       = $this->out;
        $this->out = '';

        return $out;
    }
}
