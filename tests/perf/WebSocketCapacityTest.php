<?php

declare(strict_types=1);

namespace Tests\Perf;

use App\Libraries\Realtime\ChatHub;
use App\Libraries\Realtime\SocketToken;
use App\Libraries\WebSocket\Connection;
use App\Libraries\WebSocket\WebSocketServer;
use PHPUnit\Framework\TestCase;
use Tests\Support\WsTestClient;

/**
 * MEDICIÓN (no es parte de la suite): cuántas conexiones simultáneas aguanta un proceso del servidor de tiempo real y
 * cuánto tarda en avisar a todas. Cliente y servidor comparten proceso (y CPU), así que es una cota conservadora.
 *
 *   php vendor/bin/phpunit tests/perf/WebSocketCapacityTest.php
 *   WS_CLIENTS=300,600,900 php vendor/bin/phpunit tests/perf/WebSocketCapacityTest.php
 */
final class WebSocketCapacityTest extends TestCase
{
    public function testCapacity(): void
    {
        $steps = array_map('intval', explode(',', getenv('WS_CLIENTS') ?: '100,300,600'));

        foreach ($steps as $n) {
            $hub    = new ChatHub(new SocketToken('clave-de-medicion'), 5);
            $server = new WebSocketServer('tcp://127.0.0.1:0', ['max_connections' => $n + 10, 'max_per_ip' => $n + 10, 'frames_per_10s' => 1000]);
            $server->listen();
            $server->onOpen    = static fn (Connection $c) => $hub->onOpen($c);
            $server->onMessage = static fn (Connection $c, string $t) => $hub->onMessage($c, $t);
            $server->onClose   = static fn (Connection $c) => $hub->onClose($c);

            $tokens  = new SocketToken('clave-de-medicion');
            $clients = [];
            $t0      = microtime(true);
            $failed  = 0;

            for ($i = 1; $i <= $n; $i++) {
                try {
                    $client = new WsTestClient($server->port());
                } catch (\Throwable) {
                    $failed++;

                    continue;
                }
                $client->upgrade('/ws');
                $clients[$i] = $client;
                if ($i % 25 === 0) {
                    $server->tick(0.001);
                }
            }

            // Saludo
            $deadline = microtime(true) + 30;
            $upgraded = 0;
            while (microtime(true) < $deadline && $upgraded < count($clients)) {
                $server->tick(0.005);
                $upgraded = 0;
                foreach ($clients as $client) {
                    $client->pump();
                    if (str_contains($client->buffer, "\r\n\r\n")) {
                        $upgraded++;
                    }
                }
            }
            $tHandshake = microtime(true) - $t0;

            // Autenticación
            foreach ($clients as $i => $client) {
                $client->http();
                $client->send((string) json_encode(['t' => 'auth', 'token' => $tokens->issue($i)]));
            }
            $deadline = microtime(true) + 30;
            while (microtime(true) < $deadline && $hub->connectionCount() < count($clients)) {
                $server->tick(0.005);
            }
            $tAuth = microtime(true) - $t0;

            // Aviso a todos
            foreach ($clients as $client) {
                $client->frames();
            }
            $t1 = microtime(true);
            foreach (array_keys($clients) as $i) {
                $hub->publish(1, 99, [$i]);
            }
            $got      = 0;
            $deadline = microtime(true) + 30;
            while (microtime(true) < $deadline && $got < count($clients)) {
                $server->tick(0.005);
                $got = 0;
                foreach ($clients as $client) {
                    $client->pump();
                    if (str_contains($client->buffer, '"t":"msg"')) {
                        $got++;
                    }
                }
            }
            $tPush = microtime(true) - $t1;

            fwrite(STDERR, sprintf(
                "  %4d conexiones: saludo %.2fs · autenticadas %d/%d en %.2fs · aviso a todos %d/%d en %.0f ms · memoria %.1f MB · fallidas %d\n",
                $n, $tHandshake, $hub->connectionCount(), $n, $tAuth, $got, $n, $tPush * 1000, memory_get_peak_usage(true) / 1048576, $failed,
            ));

            $server->stop();
            unset($clients, $server, $hub);
            gc_collect_cycles();
        }

        $this->assertTrue(true);
    }
}
