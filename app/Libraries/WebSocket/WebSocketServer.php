<?php

declare(strict_types=1);

namespace App\Libraries\WebSocket;

use RuntimeException;
use Throwable;

/**
 * Servidor WebSocket (RFC 6455) de un solo proceso, sin dependencias: sockets no bloqueantes + stream_select.
 *
 * Está pensado para EMPUJAR avisos a navegadores: acepta tramas de texto pequeñas (autenticación, latidos), responde
 * ping/pong y cierra de forma ordenada. No ejecuta lógica de negocio: la aplicación se engancha con los callbacks
 * `onOpen`, `onMessage` y `onClose`, y llama a `tick()` en su bucle.
 *
 * Defensas: tiempo máximo para completar el saludo, tamaño máximo de cabeceras/tramas/mensajes, límite de conexiones
 * totales y por IP, límite de tramas por ventana, validación de Origin, corte de clientes lentos (cola de salida
 * acotada) y cierre de conexiones inactivas.
 *
 * Capacidad: stream_select admite ~1000 sockets por proceso en Linux (menos en Windows). Para más usuarios simultáneos se
 * levantan varios procesos en puertos distintos detrás del proxy (ver docs/INTEGRACIONES.md).
 */
final class WebSocketServer
{
    /** @var (callable(Connection): void)|null */
    public $onOpen = null;

    /** @var (callable(Connection, string): void)|null */
    public $onMessage = null;

    /** @var (callable(Connection): void)|null */
    public $onClose = null;

    /** @var (callable(string, string): void)|null nivel, mensaje */
    public $logger = null;

    private const DEFAULTS = [
        'path'              => '/ws',
        'allowed_origins'   => [],          // vacío = no se valida (solo desarrollo)
        'max_connections'   => 900,
        'max_per_ip'        => 20,
        'max_frame_bytes'   => 4096,
        'max_message_bytes' => 4096,
        'max_header_bytes'  => 8192,
        'max_output_bytes'  => 65536,
        'handshake_timeout' => 5.0,
        'idle_timeout'      => 75.0,
        'close_linger'      => 1.0,         // tras enviar un cierre, cuánto esperar la confirmación del cliente
        'frames_per_10s'    => 40,
        'proxy_header'      => '',          // p. ej. X-Real-IP; solo se confía si el par es un proxy de confianza
        'trusted_proxies'   => ['127.0.0.1', '::1'],
    ];

    /** @var array<string, mixed> */
    private array $options;

    /** @var resource|null */
    private $listener = null;

    /** @var array<int, Connection> */
    private array $connections = [];

    /** @var array<int, int> id de recurso => id de conexión */
    private array $socketIndex = [];

    private int $nextId = 1;

    /**
     * @param array<string, mixed> $options ver DEFAULTS
     */
    public function __construct(private readonly string $address, array $options = [])
    {
        $this->options = array_replace(self::DEFAULTS, $options);

        // stream_select() no puede vigilar más sockets que FD_SETSIZE: ~250 en PHP para Windows, 1024 en Linux (menos los
        // archivos que el proceso tenga abiertos). Pasado ese límite las conexiones quedarían sin atender, así que se
        // rechazan con 503 en vez de aceptarlas y dejarlas colgadas.
        $this->options['max_connections'] = min((int) $this->options['max_connections'], self::selectLimit());
        $this->options['allowed_origins'] = array_map(static fn (string $o): string => strtolower(rtrim($o, '/')), (array) $this->options['allowed_origins']);
    }

    /** Máximo de conexiones que este PHP puede atender con stream_select(). */
    public static function selectLimit(): int
    {
        return PHP_OS_FAMILY === 'Windows' ? 240 : 950;
    }

    public function listen(): void
    {
        // La cola de conexiones pendientes por defecto es de solo 32: tras un reinicio, miles de navegadores se reconectan casi a la vez.
        $context  = stream_context_create(['socket' => ['backlog' => 1024]]);
        $listener = @stream_socket_server($this->address, $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
        if ($listener === false) {
            throw new RuntimeException("No se pudo abrir {$this->address}: {$error} ({$errno})");
        }

        stream_set_blocking($listener, false);
        $this->listener = $listener;
    }

    /** Puerto real en el que escucha (útil cuando se pidió el puerto 0). */
    public function port(): int
    {
        $name = (string) stream_socket_get_name($this->listener, false);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    public function connectionCount(): int
    {
        return count($this->connections);
    }

    /** @return list<Connection> */
    public function connections(): array
    {
        return array_values($this->connections);
    }

    /** Una vuelta del bucle: acepta, lee, procesa, escribe y aplica los tiempos límite. */
    public function tick(float $timeout = 0.2): void
    {
        $read = [$this->listener];
        $write = [];
        foreach ($this->connections as $c) {
            $read[] = $c->socket;
            if ($c->out !== '') {
                $write[] = $c->socket;
            }
        }
        $except = null;

        $ready = @stream_select($read, $write, $except, (int) floor($timeout), (int) (($timeout - floor($timeout)) * 1_000_000));
        if ($ready === false) {
            $read = [];   // interrumpido por una señal: se sigue con el mantenimiento
        }

        foreach ($read as $socket) {
            if ($socket === $this->listener) {
                $this->acceptAll();

                continue;
            }

            $conn = $this->connections[$this->socketIndex[(int) $socket] ?? 0] ?? null;
            if ($conn !== null) {
                $this->receive($conn);
            }
        }

        foreach ($this->connections as $conn) {
            $this->flush($conn);
        }

        $this->housekeeping();
    }

    /** Cierra a todos con un aviso y libera el puerto. */
    public function stop(): void
    {
        foreach ($this->connections as $conn) {
            $conn->close(1001, 'Servidor reiniciándose');
            $this->flush($conn);
        }
        foreach ($this->connections as $conn) {
            $this->drop($conn);
        }

        if ($this->listener !== null) {
            @fclose($this->listener);
            $this->listener = null;
        }
    }

    // ------------------------------------------------------------------
    // Conexiones
    // ------------------------------------------------------------------

    private function acceptAll(): void
    {
        for ($i = 0; $i < 64; $i++) {
            $client = @stream_socket_accept($this->listener, 0, $peer);
            if ($client === false) {
                return;
            }

            if (count($this->connections) >= $this->options['max_connections']) {
                @fwrite($client, "HTTP/1.1 503 Service Unavailable\r\nConnection: close\r\nContent-Length: 0\r\n\r\n");
                @fclose($client);
                $this->log('warning', 'Conexión rechazada: servidor lleno.');

                continue;
            }

            stream_set_blocking($client, false);
            $conn = new Connection($this->nextId++, $client, $this->ipOf((string) $peer), (int) $this->options['max_output_bytes']);
            $this->connections[$conn->id]         = $conn;
            $this->socketIndex[(int) $client]     = $conn->id;
        }
    }

    private function receive(Connection $conn): void
    {
        $data = @fread($conn->socket, 8192);
        if ($data === false || ($data === '' && feof($conn->socket))) {
            $this->drop($conn);

            return;
        }
        if ($data === '') {
            return;
        }

        $conn->lastActivity = microtime(true);
        $conn->in .= $data;

        if ($conn->state === Connection::HANDSHAKE) {
            $this->handshake($conn);
        }

        if ($conn->state === Connection::OPEN) {
            $this->readFrames($conn);
        } elseif ($conn->state === Connection::CLOSING) {
            $this->waitForClose($conn);
        }
    }

    private function flush(Connection $conn): void
    {
        if ($conn->out === '' || $conn->state === Connection::CLOSED) {
            return;
        }

        $written = @fwrite($conn->socket, $conn->out);
        if ($written === false) {
            if (feof($conn->socket)) {
                $conn->dropNow = true;
            }

            return;
        }

        if ($written > 0) {
            $conn->out = (string) substr($conn->out, $written);
        }
    }

    private function drop(Connection $conn): void
    {
        if ($conn->state === Connection::CLOSED) {
            return;
        }

        $conn->state = Connection::CLOSED;
        unset($this->connections[$conn->id], $this->socketIndex[(int) $conn->socket]);
        @fclose($conn->socket);

        if ($conn->announced && $this->onClose !== null) {
            $this->safely(fn () => ($this->onClose)($conn));
        }
    }

    private function housekeeping(): void
    {
        $now = microtime(true);

        foreach (array_values($this->connections) as $conn) {
            if ($conn->dropNow || ($conn->state === Connection::HANDSHAKE && $now - $conn->connectedAt > $this->options['handshake_timeout'])) {
                $this->drop($conn);

                continue;
            }

            if ($conn->state === Connection::OPEN && $now - $conn->lastActivity > $this->options['idle_timeout']) {
                $conn->close(1001, 'Inactividad');
                $this->flush($conn);

                continue;
            }

            if ($conn->state === Connection::CLOSING) {
                $flushed = $conn->out === '';
                if (($flushed && ($conn->dropWhenFlushed || $now - (float) $conn->closingSince > $this->options['close_linger'])) || $now - (float) $conn->closingSince > 5.0) {
                    $this->drop($conn);
                }
            }
        }
    }

    // ------------------------------------------------------------------
    // Saludo HTTP → WebSocket
    // ------------------------------------------------------------------

    private function handshake(Connection $conn): void
    {
        $end = strpos($conn->in, "\r\n\r\n");
        if ($end === false) {
            if (strlen($conn->in) > $this->options['max_header_bytes']) {
                $this->respond($conn, 431, 'Request Header Fields Too Large');
            }

            return;
        }

        $lines   = explode("\r\n", substr($conn->in, 0, $end));
        $conn->in = (string) substr($conn->in, $end + 4);

        if (preg_match('#^GET (\S+) HTTP/1\.1$#', (string) array_shift($lines), $m) !== 1) {
            $this->respond($conn, 400, 'Bad Request');

            return;
        }

        $headers = [];
        foreach ($lines as $line) {
            $colon = strpos($line, ':');
            if ($colon === false || $colon === 0) {
                $this->respond($conn, 400, 'Bad Request');

                return;
            }
            $headers[strtolower(trim(substr($line, 0, $colon)))] = trim(substr($line, $colon + 1));
        }

        $path = (string) (parse_url($m[1], PHP_URL_PATH) ?: '/');

        if (strtolower($headers['upgrade'] ?? '') !== 'websocket') {
            $path === '/health' ? $this->respond($conn, 200, 'OK', 'ok') : $this->respond($conn, 404, 'Not Found');

            return;
        }

        if ($path !== $this->options['path']) {
            $this->respond($conn, 404, 'Not Found');

            return;
        }

        $tokens = array_map('trim', explode(',', strtolower($headers['connection'] ?? '')));
        if (! in_array('upgrade', $tokens, true) || ($headers['sec-websocket-version'] ?? '') !== '13') {
            $this->respond($conn, 426, 'Upgrade Required', '', ['Sec-WebSocket-Version' => '13']);

            return;
        }

        $key = $headers['sec-websocket-key'] ?? '';
        if (! Rfc6455::isValidKey($key)) {
            $this->respond($conn, 400, 'Bad Request');

            return;
        }

        $origin = strtolower(rtrim($headers['origin'] ?? '', '/'));
        if ($this->options['allowed_origins'] !== [] && $origin !== '' && ! in_array($origin, $this->options['allowed_origins'], true)) {
            $this->log('warning', "Origen no permitido: {$origin}");
            $this->respond($conn, 403, 'Forbidden');

            return;
        }

        // Detrás de un proxy la IP real viene en una cabecera, y solo se confía en ella si el par es el proxy.
        $proxyHeader = strtolower((string) $this->options['proxy_header']);
        if ($proxyHeader !== '' && isset($headers[$proxyHeader]) && in_array($conn->ip, $this->options['trusted_proxies'], true)) {
            $forwarded = trim(explode(',', $headers[$proxyHeader])[0]);
            if (filter_var($forwarded, FILTER_VALIDATE_IP) !== false) {
                $conn->ip = $forwarded;
            }
        }

        $sameIp = 0;
        foreach ($this->connections as $other) {
            if ($other->state === Connection::OPEN && $other->ip === $conn->ip) {
                $sameIp++;
            }
        }
        if ($sameIp >= $this->options['max_per_ip']) {
            $this->respond($conn, 429, 'Too Many Requests');

            return;
        }

        $conn->out .= "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: " . Rfc6455::acceptKey($key) . "\r\n\r\n";
        $conn->state        = Connection::OPEN;
        $conn->announced    = true;
        $conn->lastActivity = microtime(true);

        if ($this->onOpen !== null) {
            $this->safely(fn () => ($this->onOpen)($conn), $conn);
        }
    }

    /**
     * @param array<string, string> $headers
     */
    private function respond(Connection $conn, int $status, string $reason, string $body = '', array $headers = []): void
    {
        $extra = '';
        foreach ($headers as $name => $value) {
            $extra .= "{$name}: {$value}\r\n";
        }

        $conn->out .= "HTTP/1.1 {$status} {$reason}\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Length: " . strlen($body) . "\r\nConnection: close\r\nCache-Control: no-store\r\n{$extra}\r\n{$body}";
        $conn->state           = Connection::CLOSING;
        $conn->closingSince    = microtime(true);
        $conn->dropWhenFlushed = true;
        $conn->in              = '';
    }

    // ------------------------------------------------------------------
    // Tramas
    // ------------------------------------------------------------------

    private function readFrames(Connection $conn): void
    {
        try {
            while ($conn->state === Connection::OPEN) {
                $frame = Rfc6455::decode($conn->in, (int) $this->options['max_frame_bytes']);
                if ($frame === null) {
                    return;
                }

                $conn->in = (string) substr($conn->in, $frame['consumed']);
                $this->handleFrame($conn, $frame);
            }
        } catch (ProtocolException $e) {
            $conn->close($e->closeCode, $e->getMessage());
        }
    }

    /**
     * @param array{fin: bool, opcode: int, payload: string, consumed: int} $frame
     */
    private function handleFrame(Connection $conn, array $frame): void
    {
        $now = microtime(true);
        $conn->recentFrames   = array_values(array_filter($conn->recentFrames, static fn (float $t): bool => $now - $t < 10.0));
        $conn->recentFrames[] = $now;
        if (count($conn->recentFrames) > $this->options['frames_per_10s']) {
            $conn->close(1008, 'Demasiados mensajes.');

            return;
        }

        switch ($frame['opcode']) {
            case Rfc6455::OP_PING:
                $conn->out .= Rfc6455::encode($frame['payload'], Rfc6455::OP_PONG);

                return;

            case Rfc6455::OP_PONG:
                return;

            case Rfc6455::OP_CLOSE:
                $code = strlen($frame['payload']) >= 2 ? unpack('n', $frame['payload'])[1] : 1000;
                $conn->close($code >= 1000 && $code < 5000 ? $code : 1002);
                $conn->dropWhenFlushed = true;

                return;

            case Rfc6455::OP_BINARY:
                $conn->close(1003, 'Solo se aceptan mensajes de texto.');

                return;

            case Rfc6455::OP_TEXT:
                if ($conn->fragments !== null) {
                    throw new ProtocolException(1002, 'Mensaje fragmentado incompleto.');
                }
                if (! $frame['fin']) {
                    $conn->fragments = $frame['payload'];

                    return;
                }
                $this->deliver($conn, $frame['payload']);

                return;

            case Rfc6455::OP_CONTINUATION:
                if ($conn->fragments === null) {
                    throw new ProtocolException(1002, 'Continuación sin mensaje.');
                }
                if (strlen($conn->fragments) + strlen($frame['payload']) > $this->options['max_message_bytes']) {
                    throw new ProtocolException(1009, 'Mensaje demasiado grande.');
                }
                $conn->fragments .= $frame['payload'];
                if ($frame['fin']) {
                    $text            = $conn->fragments;
                    $conn->fragments = null;
                    $this->deliver($conn, $text);
                }

                return;
        }
    }

    private function deliver(Connection $conn, string $text): void
    {
        if (! mb_check_encoding($text, 'UTF-8')) {
            $conn->close(1007, 'UTF-8 inválido.');

            return;
        }

        if ($this->onMessage !== null) {
            $this->safely(fn () => ($this->onMessage)($conn, $text), $conn);
        }
    }

    /** Conexión que ya empezó a cerrarse: solo interesa saber si el cliente confirma el cierre. */
    private function waitForClose(Connection $conn): void
    {
        try {
            while (($frame = Rfc6455::decode($conn->in, (int) $this->options['max_frame_bytes'])) !== null) {
                $conn->in = (string) substr($conn->in, $frame['consumed']);
                if ($frame['opcode'] === Rfc6455::OP_CLOSE) {
                    $conn->dropWhenFlushed = true;
                    $conn->in              = '';

                    return;
                }
            }
        } catch (ProtocolException) {
            $conn->dropWhenFlushed = true;
            $conn->in              = '';
        }
    }

    // ------------------------------------------------------------------

    private function ipOf(string $peer): string
    {
        $colon = strrpos($peer, ':');
        $host  = $colon === false ? $peer : substr($peer, 0, $colon);

        return trim($host, '[]');
    }

    /** Un error en la aplicación nunca debe tumbar el bucle del servidor. */
    private function safely(callable $callback, ?Connection $conn = null): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            $this->log('error', 'Error en el manejador: ' . $e->getMessage());
            $conn?->close(1011, 'Error interno.');
        }
    }

    private function log(string $level, string $message): void
    {
        if ($this->logger !== null) {
            ($this->logger)($level, $message);
        }
    }
}
