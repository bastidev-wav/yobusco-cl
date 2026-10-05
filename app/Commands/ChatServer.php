<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Realtime\ChatHub;
use App\Libraries\Realtime\MessageFeed;
use App\Libraries\Realtime\SocketToken;
use App\Libraries\WebSocket\WebSocketServer;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Platform;
use Throwable;

/**
 * Servidor de tiempo real del chat (WebSocket). Es un proceso de larga duración: se deja corriendo con systemd o
 * Supervisor (ver docs/INTEGRACIONES.md). Si se cae, el chat sigue funcionando por consultas periódicas.
 */
class ChatServer extends BaseCommand
{
    protected $group       = 'YoBusco';
    protected $name        = 'app:chat-server';
    protected $description = 'Servidor WebSocket del chat: avisa al navegador en el acto cuando llega un mensaje.';
    protected $usage       = 'app:chat-server [--listen tcp://127.0.0.1:8091]';
    protected $options     = ['--listen' => 'Dirección en la que escuchar (por defecto platform.chatWsListen).'];

    private bool $stop = false;

    public function run(array $params): int
    {
        $config = config(Platform::class);
        $listen = is_string(CLI::getOption('listen')) ? (string) CLI::getOption('listen') : $config->chatWsListen;

        $hub    = new ChatHub(SocketToken::make(), max($config->chatWsMaxPerUser, 1));
        $feed   = new MessageFeed();
        $server = new WebSocketServer($listen, [
            'allowed_origins' => $this->origins($config), 'max_connections' => $config->chatWsMaxConnections, 'max_per_ip' => $config->chatWsMaxPerIp,
            'proxy_header' => $config->chatWsProxyHeader,
        ]);

        $server->onOpen    = static fn ($conn) => $hub->onOpen($conn);
        $server->onMessage = static fn ($conn, string $text) => $hub->onMessage($conn, $text);
        $server->onClose   = static fn ($conn) => $hub->onClose($conn);
        $server->logger    = static function (string $level, string $message): void {
            log_message($level, '[chat-server] ' . $message);
        };

        try {
            $server->listen();
        } catch (Throwable $e) {
            CLI::error($e->getMessage());

            return EXIT_ERROR;
        }

        $this->trapSignals();
        set_time_limit(0);
        $feed->startAtLatest();

        CLI::write('Chat en tiempo real escuchando en ' . $listen . ' (puerto ' . $server->port() . '). Ctrl+C para detener.', 'green');

        $everyMs   = max($config->chatWsFeedMs, 100) / 1000;
        $nextFeed  = 0.0;
        $nextStats = time() + 300;

        while (! $this->stop) {
            $server->tick(0.1);
            $now = microtime(true);

            if ($now >= $nextFeed) {
                $nextFeed = $now + $everyMs;
                $this->deliver($feed, $hub);
                $hub->sweep($server->connections());
            }

            if (time() >= $nextStats) {
                $nextStats = time() + 300;
                log_message('info', sprintf('[chat-server] %d conexiones, %d usuarios, %d MB', $hub->connectionCount(), $hub->userCount(), (int) (memory_get_usage(true) / 1048576)));
            }
        }

        $server->stop();
        CLI::write('Servidor detenido.');

        return EXIT_SUCCESS;
    }

    private function deliver(MessageFeed $feed, ChatHub $hub): void
    {
        try {
            foreach ($feed->fetchNew() as $event) {
                $hub->publish($event['conversation_id'], $event['message_id'], $event['users']);
            }
        } catch (Throwable $e) {
            // Típico: "MySQL server has gone away" tras horas de inactividad. Se reconecta y se reintenta en el próximo ciclo.
            log_message('error', '[chat-server] No se pudo leer los mensajes nuevos: ' . $e->getMessage());
            try {
                db_connect()->reconnect();
            } catch (Throwable) {
            }
        }
    }

    /** @return list<string> */
    private function origins(Platform $config): array
    {
        $configured = array_filter(array_map('trim', explode(',', $config->chatWsOrigins)));
        if ($configured !== []) {
            return array_values($configured);
        }

        $parts = parse_url(base_url());

        return isset($parts['scheme'], $parts['host']) ? [$parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '')] : [];
    }

    private function trapSignals(): void
    {
        if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, fn () => $this->stop = true);
            pcntl_signal(SIGINT, fn () => $this->stop = true);
        } elseif (function_exists('sapi_windows_set_ctrl_handler')) {
            sapi_windows_set_ctrl_handler(function (): void {
                $this->stop = true;
            });
        }
    }
}
