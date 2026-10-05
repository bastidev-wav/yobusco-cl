<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Libraries\WebSocket\Rfc6455;
use App\Libraries\WebSocket\WebSocketServer;

/**
 * Cliente WebSocket mínimo para probar el servidor EN EL MISMO PROCESO: no bloquea, y quien lo usa alterna
 * `$server->tick()` con `pump()` (ver `WsTestClient::until`).
 */
final class WsTestClient
{
    /** @var resource */
    public $socket;

    public string $buffer = '';

    public function __construct(int $port)
    {
        $socket = stream_socket_client("tcp://127.0.0.1:{$port}", $errno, $error, 2);
        if ($socket === false) {
            throw new \RuntimeException("No se pudo conectar al servidor de prueba: {$error}");
        }

        stream_set_blocking($socket, false);
        $this->socket = $socket;
    }

    public function __destruct()
    {
        if (is_resource($this->socket)) {
            @fclose($this->socket);
        }
    }

    public function write(string $raw): void
    {
        @fwrite($this->socket, $raw);
    }

    /**
     * @param array<string, string> $headers cabeceras extra o reemplazos (valor null no existe: usa sendRaw)
     */
    public function upgrade(string $path = '/ws', array $headers = [], ?string $key = null): string
    {
        $key ??= base64_encode(random_bytes(16));
        $headers = $headers + ['Host' => 'localhost', 'Upgrade' => 'websocket', 'Connection' => 'Upgrade', 'Sec-WebSocket-Key' => $key, 'Sec-WebSocket-Version' => '13'];

        $request = "GET {$path} HTTP/1.1\r\n";
        foreach ($headers as $name => $value) {
            $request .= "{$name}: {$value}\r\n";
        }
        $this->write($request . "\r\n");

        return $key;
    }

    public function pump(): void
    {
        $data = @fread($this->socket, 65536);
        if (is_string($data) && $data !== '') {
            $this->buffer .= $data;
        }
    }

    public function closedByServer(): bool
    {
        return feof($this->socket);
    }

    /** Respuesta HTTP completa (cabeceras + cuerpo según Content-Length) si ya llegó. */
    public function http(): ?array
    {
        $end = strpos($this->buffer, "\r\n\r\n");
        if ($end === false) {
            return null;
        }

        $head   = substr($this->buffer, 0, $end);
        $length = preg_match('/^Content-Length: (\d+)/mi', $head, $m) === 1 ? (int) $m[1] : 0;
        if (strlen($this->buffer) < $end + 4 + $length) {
            return null;
        }

        $lines  = explode("\r\n", $head);
        $status = (int) substr($lines[0], 9, 3);
        $parsed = [];
        foreach (array_slice($lines, 1) as $line) {
            [$k, $v] = explode(':', $line, 2) + [1 => ''];
            $parsed[strtolower($k)] = trim($v);
        }
        $body         = substr($this->buffer, $end + 4, $length);
        $this->buffer = (string) substr($this->buffer, $end + 4 + $length);

        return ['status' => $status, 'headers' => $parsed, 'body' => $body];
    }

    /** Envía un mensaje de texto (enmascarado, como lo haría un navegador). */
    public function send(string $text): void
    {
        $this->write(Rfc6455::encodeMasked($text));
    }

    /**
     * Tramas del servidor recibidas hasta ahora (sin máscara).
     *
     * @return list<array{opcode: int, payload: string}>
     */
    public function frames(): array
    {
        $frames = [];
        while (strlen($this->buffer) >= 2) {
            $len    = ord($this->buffer[1]) & 0x7F;
            $offset = 2;
            if ($len === 126) {
                if (strlen($this->buffer) < 4) {
                    break;
                }
                $len    = unpack('n', substr($this->buffer, 2, 2))[1];
                $offset = 4;
            } elseif ($len === 127) {
                if (strlen($this->buffer) < 10) {
                    break;
                }
                $len    = unpack('J', substr($this->buffer, 2, 8))[1];
                $offset = 10;
            }
            if (strlen($this->buffer) < $offset + $len) {
                break;
            }

            $frames[]     = ['opcode' => ord($this->buffer[0]) & 0x0F, 'payload' => substr($this->buffer, $offset, $len)];
            $this->buffer = (string) substr($this->buffer, $offset + $len);
        }

        return $frames;
    }

    /**
     * Hace girar el servidor y lee los clientes hasta que se cumpla la condición (o pase el tiempo).
     *
     * @param list<WsTestClient> $clients
     */
    public static function until(WebSocketServer $server, array $clients, callable $condition, float $seconds = 3.0): bool
    {
        $deadline = microtime(true) + $seconds;
        do {
            $server->tick(0.01);
            foreach ($clients as $client) {
                $client->pump();
            }
            if ($condition()) {
                return true;
            }
        } while (microtime(true) < $deadline);

        return false;
    }
}
