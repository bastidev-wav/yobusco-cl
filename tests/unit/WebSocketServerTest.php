<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\WebSocket\Connection;
use App\Libraries\WebSocket\Rfc6455;
use App\Libraries\WebSocket\WebSocketServer;
use PHPUnit\Framework\TestCase;
use Tests\Support\WsTestClient;

/**
 * Servidor WebSocket con sockets reales dentro del mismo proceso: saludo, mensajes, latidos, cierre ordenado y las
 * defensas (origen, tamaños, límites, tiempos, clientes lentos).
 */
final class WebSocketServerTest extends TestCase
{
    /** @var list<WebSocketServer> */
    private array $servers = [];

    /** @var list<array{string, mixed}> */
    private array $events = [];

    protected function tearDown(): void
    {
        foreach ($this->servers as $server) {
            $server->stop();
        }
        $this->servers = [];
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $options
     */
    private function server(array $options = []): WebSocketServer
    {
        $server = new WebSocketServer('tcp://127.0.0.1:0', $options);
        $server->listen();
        $server->onOpen    = function (Connection $c): void { $this->events[] = ['open', $c->id]; };
        $server->onMessage = function (Connection $c, string $text): void { $this->events[] = ['message', $text]; };
        $server->onClose   = function (Connection $c): void { $this->events[] = ['close', $c->id]; };
        $this->servers[]   = $server;

        return $server;
    }

    private function open(WebSocketServer $server, array $headers = []): WsTestClient
    {
        $client = new WsTestClient($server->port());
        $client->upgrade('/ws', $headers);
        $this->assertTrue(WsTestClient::until($server, [$client], fn () => str_contains($client->buffer, "\r\n\r\n")), 'No llegó la respuesta al saludo.');

        return $client;
    }

    private function events(string $type): array
    {
        return array_values(array_map(static fn (array $e) => $e[1], array_filter($this->events, static fn (array $e): bool => $e[0] === $type)));
    }

    // ---------------------------------------------------------------- Saludo

    public function testHandshakeUpgradesAndAnnouncesTheConnection(): void
    {
        $server = $this->server();
        $key    = base64_encode(random_bytes(16));
        $client = new WsTestClient($server->port());
        $client->upgrade('/ws', [], $key);

        WsTestClient::until($server, [$client], fn () => str_contains($client->buffer, "\r\n\r\n"));
        $response = $client->http();

        $this->assertSame(101, $response['status']);
        $this->assertSame('websocket', strtolower($response['headers']['upgrade']));
        $this->assertSame(Rfc6455::acceptKey($key), $response['headers']['sec-websocket-accept']);
        $this->assertCount(1, $this->events('open'));
        $this->assertSame(1, $server->connectionCount());
    }

    public function testWrongPathsAndNonUpgradeRequestsGetPlainHttpAnswers(): void
    {
        $server = $this->server();

        $health = new WsTestClient($server->port());
        $health->write("GET /health HTTP/1.1\r\nHost: x\r\n\r\n");
        WsTestClient::until($server, [$health], fn () => str_contains($health->buffer, "\r\n\r\n"));
        $response = $health->http();
        $this->assertSame(200, $response['status']);
        $this->assertSame('ok', $response['body'], 'Sirve para el monitoreo y no revela datos.');

        $other = new WsTestClient($server->port());
        $other->upgrade('/otra');
        WsTestClient::until($server, [$other], fn () => str_contains($other->buffer, "\r\n\r\n"));
        $this->assertSame(404, $other->http()['status']);

        $plain = new WsTestClient($server->port());
        $plain->write("GET / HTTP/1.1\r\nHost: x\r\n\r\n");
        WsTestClient::until($server, [$plain], fn () => str_contains($plain->buffer, "\r\n\r\n"));
        $this->assertSame(404, $plain->http()['status']);
        $this->assertSame([], $this->events('open'), 'Ninguna de esas conexiones llegó a abrirse.');
    }

    public function testInvalidHandshakesAreRefused(): void
    {
        $server = $this->server();
        $cases  = [
            'sin clave' => [['Sec-WebSocket-Key' => ''], 400],
            'clave corta' => [['Sec-WebSocket-Key' => 'abc'], 400],
            'versión vieja' => [['Sec-WebSocket-Version' => '8'], 426],
            'sin Connection: upgrade' => [['Connection' => 'keep-alive'], 426],
        ];

        foreach ($cases as $label => [$headers, $status]) {
            $client = new WsTestClient($server->port());
            $client->upgrade('/ws', $headers);
            WsTestClient::until($server, [$client], fn () => str_contains($client->buffer, "\r\n\r\n"));
            $this->assertSame($status, $client->http()['status'], $label);
        }

        $garbage = new WsTestClient($server->port());
        $garbage->write("ESTO NO ES HTTP\r\n\r\n");
        WsTestClient::until($server, [$garbage], fn () => str_contains($garbage->buffer, "\r\n\r\n"));
        $this->assertSame(400, $garbage->http()['status']);

        $this->assertSame([], $this->events('open'));
    }

    public function testConnectionHeaderMayListSeveralTokens(): void
    {
        $server = $this->server();
        $client = new WsTestClient($server->port());
        $client->upgrade('/ws', ['Connection' => 'keep-alive, Upgrade']);   // Firefox lo envía así
        WsTestClient::until($server, [$client], fn () => str_contains($client->buffer, "\r\n\r\n"));

        $this->assertSame(101, $client->http()['status']);
    }

    public function testOnlyAllowedOriginsMayConnect(): void
    {
        $server = $this->server(['allowed_origins' => ['https://yobusco.cl']]);

        $evil = new WsTestClient($server->port());
        $evil->upgrade('/ws', ['Origin' => 'https://malo.example']);
        WsTestClient::until($server, [$evil], fn () => str_contains($evil->buffer, "\r\n\r\n"));
        $this->assertSame(403, $evil->http()['status'], 'Otro sitio no puede abrir el socket con la sesión de nuestro usuario.');

        $good = $this->open($server, ['Origin' => 'https://YOBUSCO.cl/']);
        $this->assertSame(101, $good->http()['status'], 'Se compara sin importar mayúsculas ni barra final.');
        $this->assertCount(1, $this->events('open'));
    }

    public function testAHandshakeThatNeverFinishesIsDropped(): void
    {
        $server = $this->server(['handshake_timeout' => 0.2]);
        $client = new WsTestClient($server->port());
        $client->write("GET /ws HTTP/1.1\r\nHost: x\r\n");   // sin la línea en blanco final

        $this->assertTrue(WsTestClient::until($server, [$client], fn () => $client->closedByServer(), 2.0));
        $this->assertSame(0, $server->connectionCount());
    }

    public function testHugeHeadersAreRefused(): void
    {
        $server = $this->server(['max_header_bytes' => 512]);
        $client = new WsTestClient($server->port());
        $client->write("GET /ws HTTP/1.1\r\nX-Relleno: " . str_repeat('a', 2000));

        WsTestClient::until($server, [$client], fn () => str_contains($client->buffer, "\r\n\r\n"));
        $this->assertSame(431, $client->http()['status']);
    }

    // ---------------------------------------------------------------- Mensajes

    public function testTextMessagesReachTheApplicationAndItCanReply(): void
    {
        $server = $this->server();
        $server->onMessage = function (Connection $c, string $text): void {
            $this->events[] = ['message', $text];
            $c->send(mb_strtoupper($text));
        };
        $client = $this->open($server);
        $client->http();

        $client->send('hola ñandú');
        $got = [];
        WsTestClient::until($server, [$client], function () use ($client, &$got): bool {
            $got = array_merge($got, $client->frames());

            return $got !== [];
        });

        $this->assertSame(['hola ñandú'], $this->events('message'));
        $this->assertSame(Rfc6455::OP_TEXT, $got[0]['opcode']);
        $this->assertSame('HOLA ÑANDÚ', $got[0]['payload']);
    }

    public function testPingGetsAPongWithTheSamePayload(): void
    {
        $server = $this->server();
        $client = $this->open($server);
        $client->http();

        $client->write(Rfc6455::encodeMasked('latido', Rfc6455::OP_PING));
        $frames = [];
        WsTestClient::until($server, [$client], function () use ($client, &$frames): bool {
            $frames = array_merge($frames, $client->frames());

            return $frames !== [];
        });

        $this->assertSame(Rfc6455::OP_PONG, $frames[0]['opcode']);
        $this->assertSame('latido', $frames[0]['payload']);
        $this->assertSame([], $this->events('message'), 'Los latidos de protocolo no llegan a la aplicación.');
    }

    public function testFragmentedMessagesAreReassembled(): void
    {
        $server = $this->server();
        $client = $this->open($server);

        $client->write(Rfc6455::encodeMasked('ho', Rfc6455::OP_TEXT, false));
        $client->write(Rfc6455::encodeMasked('l', Rfc6455::OP_CONTINUATION, false));
        $client->write(Rfc6455::encodeMasked('a', Rfc6455::OP_CONTINUATION, true));

        $this->assertTrue(WsTestClient::until($server, [$client], fn () => $this->events('message') !== []));
        $this->assertSame(['hola'], $this->events('message'));
    }

    /**
     * @return array<string, array{string, int}> trama maliciosa => código de cierre esperado
     */
    public static function badFrames(): array
    {
        return [
            'binario' => [Rfc6455::encodeMasked('x', Rfc6455::OP_BINARY), 1003],
            'sin enmascarar' => [Rfc6455::encode('x'), 1002],
            'continuación suelta' => [Rfc6455::encodeMasked('x', Rfc6455::OP_CONTINUATION), 1002],
            'UTF-8 inválido' => [Rfc6455::encodeMasked("\xC3\x28"), 1007],
            'demasiado grande' => [Rfc6455::encodeMasked(str_repeat('x', 5000)), 1009],
            'bits reservados' => [chr(0xC1) . chr(0x80) . 'abcd', 1002],
        ];
    }

    /**
     * @dataProvider badFrames
     */
    public function testProtocolViolationsCloseTheConnectionWithTheRightCode(string $frame, int $code): void
    {
        $server = $this->server(['max_frame_bytes' => 4096, 'close_linger' => 0.1]);
        $client = $this->open($server);
        $client->http();

        $client->write($frame);
        $frames = [];
        WsTestClient::until($server, [$client], function () use ($client, &$frames): bool {
            $frames = array_merge($frames, $client->frames());

            return $frames !== [];
        });

        $this->assertSame(Rfc6455::OP_CLOSE, $frames[0]['opcode']);
        $this->assertSame($code, unpack('n', $frames[0]['payload'])[1]);
        $this->assertTrue(WsTestClient::until($server, [$client], fn () => $client->closedByServer(), 3.0), 'El servidor corta el socket tras el cierre.');
        $this->assertSame([], $this->events('message'));
    }

    public function testAnUnfinishedFragmentFollowedByANewMessageIsAProtocolError(): void
    {
        $server = $this->server();
        $client = $this->open($server);
        $client->http();

        $client->write(Rfc6455::encodeMasked('ho', Rfc6455::OP_TEXT, false));
        $client->write(Rfc6455::encodeMasked('otro', Rfc6455::OP_TEXT));

        $frames = [];
        WsTestClient::until($server, [$client], function () use ($client, &$frames): bool {
            $frames = array_merge($frames, $client->frames());

            return $frames !== [];
        });
        $this->assertSame(1002, unpack('n', $frames[0]['payload'])[1]);
    }

    public function testFragmentsAddingUpToTooMuchAreRefused(): void
    {
        $server = $this->server(['max_message_bytes' => 100, 'max_frame_bytes' => 100]);
        $client = $this->open($server);
        $client->http();

        $client->write(Rfc6455::encodeMasked(str_repeat('a', 80), Rfc6455::OP_TEXT, false));
        $client->write(Rfc6455::encodeMasked(str_repeat('b', 80), Rfc6455::OP_CONTINUATION, true));

        $frames = [];
        WsTestClient::until($server, [$client], function () use ($client, &$frames): bool {
            $frames = array_merge($frames, $client->frames());

            return $frames !== [];
        });
        $this->assertSame(1009, unpack('n', $frames[0]['payload'])[1]);
    }

    public function testFloodingClosesTheConnection(): void
    {
        $server = $this->server(['frames_per_10s' => 5]);
        $client = $this->open($server);
        $client->http();

        for ($i = 0; $i < 12; $i++) {
            $client->send('x' . $i);
        }

        $frames = [];
        WsTestClient::until($server, [$client], function () use ($client, &$frames): bool {
            $frames = array_merge($frames, $client->frames());

            return $frames !== [];
        });
        $this->assertSame(1008, unpack('n', $frames[0]['payload'])[1]);
        $this->assertLessThanOrEqual(5, count($this->events('message')));
    }

    // ---------------------------------------------------------------- Cierre y tiempos

    public function testTheClientCloseHandshakeIsEchoedAndAnnouncedOnce(): void
    {
        $server = $this->server();
        $client = $this->open($server);
        $client->http();

        $client->write(Rfc6455::encodeMasked(pack('n', 1000), Rfc6455::OP_CLOSE));
        $this->assertTrue(WsTestClient::until($server, [$client], fn () => $client->closedByServer(), 3.0));

        $this->assertCount(1, $this->events('close'));
        $this->assertSame(0, $server->connectionCount());
    }

    public function testAClientThatDisappearsIsAnnouncedAsClosed(): void
    {
        $server = $this->server();
        $client = $this->open($server);
        $this->assertSame(1, $server->connectionCount());

        fclose($client->socket);
        $this->assertTrue(WsTestClient::until($server, [], fn () => $server->connectionCount() === 0, 3.0));
        $this->assertCount(1, $this->events('close'));
    }

    public function testIdleConnectionsAreClosed(): void
    {
        $server = $this->server(['idle_timeout' => 0.3]);
        $client = $this->open($server);
        $client->http();

        $frames = [];
        $this->assertTrue(WsTestClient::until($server, [$client], function () use ($client, &$frames): bool {
            $frames = array_merge($frames, $client->frames());

            return $frames !== [];
        }, 3.0));
        $this->assertSame(1001, unpack('n', $frames[0]['payload'])[1]);
    }

    public function testActivityKeepsAConnectionAlive(): void
    {
        $server = $this->server(['idle_timeout' => 0.5]);
        $client = $this->open($server);
        $client->http();

        $until = microtime(true) + 1.2;
        while (microtime(true) < $until) {
            $client->send('{"t":"ping"}');
            WsTestClient::until($server, [$client], fn () => false, 0.15);
        }

        $this->assertSame(1, $server->connectionCount());
        $this->assertSame([], array_filter($client->frames(), static fn (array $f): bool => $f['opcode'] === Rfc6455::OP_CLOSE));
    }

    // ---------------------------------------------------------------- Límites

    public function testTheServerRefusesConnectionsBeyondItsCapacity(): void
    {
        $server  = $this->server(['max_connections' => 2]);
        $clients = [new WsTestClient($server->port()), new WsTestClient($server->port())];
        WsTestClient::until($server, $clients, fn () => $server->connectionCount() === 2);

        $third = new WsTestClient($server->port());
        WsTestClient::until($server, [$third], fn () => str_contains($third->buffer, "\r\n\r\n"));

        $this->assertSame(503, $third->http()['status']);
        $this->assertSame(2, $server->connectionCount());
    }

    public function testOneAddressCannotHoldUnlimitedOpenSockets(): void
    {
        $server = $this->server(['max_per_ip' => 2]);
        $a      = $this->open($server);
        $b      = $this->open($server);

        $c = new WsTestClient($server->port());
        $c->upgrade('/ws');
        WsTestClient::until($server, [$c], fn () => str_contains($c->buffer, "\r\n\r\n"));

        $this->assertSame(101, $a->http()['status']);
        $this->assertSame(101, $b->http()['status']);
        $this->assertSame(429, $c->http()['status']);
        $this->assertCount(2, $this->events('open'));
    }

    public function testTheRealAddressComesFromTheProxyHeaderOnlyForTrustedProxies(): void
    {
        $server = $this->server(['max_per_ip' => 1, 'proxy_header' => 'X-Real-IP']);

        // El par es 127.0.0.1 (proxy de confianza): cada cliente real cuenta por separado.
        $a = $this->open($server, ['X-Real-IP' => '203.0.113.10']);
        $b = $this->open($server, ['X-Real-IP' => '203.0.113.11']);
        $this->assertSame(101, $a->http()['status']);
        $this->assertSame(101, $b->http()['status']);

        $same = new WsTestClient($server->port());
        $same->upgrade('/ws', ['X-Real-IP' => '203.0.113.10']);
        WsTestClient::until($server, [$same], fn () => str_contains($same->buffer, "\r\n\r\n"));
        $this->assertSame(429, $same->http()['status']);

        $fake = new WsTestClient($server->port());
        $fake->upgrade('/ws', ['X-Real-IP' => 'no-es-una-ip']);
        WsTestClient::until($server, [$fake], fn () => str_contains($fake->buffer, "\r\n\r\n"));
        $this->assertSame(101, $fake->http()['status'], 'Una IP inválida se ignora y se usa la del par.');

        $untrusted = $this->server(['max_per_ip' => 1, 'proxy_header' => 'X-Real-IP', 'trusted_proxies' => ['10.9.9.9']]);
        $x         = $this->open($untrusted, ['X-Real-IP' => '203.0.113.50']);
        $y         = new WsTestClient($untrusted->port());
        $y->upgrade('/ws', ['X-Real-IP' => '203.0.113.51']);
        WsTestClient::until($untrusted, [$x, $y], fn () => str_contains($y->buffer, "\r\n\r\n"));
        $this->assertSame(429, $y->http()['status'], 'Si el par no es un proxy de confianza, la cabecera no se cree.');
    }

    public function testASlowReaderIsCutInsteadOfGrowingMemory(): void
    {
        $server = $this->server(['max_output_bytes' => 2000]);
        $client = $this->open($server);
        $client->http();

        $conn = $server->connections()[0];
        $sent = 0;
        for ($i = 0; $i < 100; $i++) {
            $sent += $conn->send(str_repeat('x', 100)) ? 1 : 0;
        }

        $this->assertLessThan(100, $sent, 'La cola de salida está acotada.');
        WsTestClient::until($server, [], fn () => $server->connectionCount() === 0, 2.0);
        $this->assertSame(0, $server->connectionCount());
    }

    public function testApplicationErrorsDoNotBringTheServerDown(): void
    {
        $server = $this->server();
        $server->onMessage = static function (): void {
            throw new \RuntimeException('falló la aplicación');
        };
        $logged = [];
        $server->logger = static function (string $level, string $message) use (&$logged): void {
            $logged[] = $level . ': ' . $message;
        };

        $client = $this->open($server);
        $client->http();
        $client->send('hola');

        $frames = [];
        WsTestClient::until($server, [$client], function () use ($client, &$frames): bool {
            $frames = array_merge($frames, $client->frames());

            return $frames !== [];
        });

        $this->assertSame(1011, unpack('n', $frames[0]['payload'])[1], 'Solo esa conexión se cierra.');
        $this->assertStringContainsString('falló la aplicación', implode("\n", $logged));

        $other = $this->open($server);
        $this->assertSame(101, $other->http()['status'], 'El servidor sigue atendiendo.');
    }

    public function testStopSaysGoodbyeToEveryone(): void
    {
        $server = $this->server();
        $client = $this->open($server);
        $client->http();

        $server->stop();
        $client->pump();
        $frames = $client->frames();

        $this->assertSame(Rfc6455::OP_CLOSE, $frames[0]['opcode']);
        $this->assertSame(1001, unpack('n', $frames[0]['payload'])[1]);
        $this->assertCount(1, $this->events('close'));
    }

    public function testTheCapacityIsCappedToWhatSelectCanActuallyWatch(): void
    {
        // Pasado el límite de stream_select() las conexiones quedarían sin atender: se rechazan con 503 antes de eso.
        $limit = WebSocketServer::selectLimit();
        $this->assertSame(PHP_OS_FAMILY === 'Windows' ? 240 : 950, $limit);

        $server = $this->server(['max_connections' => 100000]);
        $this->assertSame(0, $server->connectionCount());
        $this->assertLessThanOrEqual(1024, $limit);
    }

    public function testListeningOnAnUnusableAddressFailsWithAClearMessage(): void
    {
        $busy = new WebSocketServer('tcp://999.999.999.999:1');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No se pudo abrir');
        $busy->listen();
    }
}
