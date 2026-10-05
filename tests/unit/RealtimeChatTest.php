<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\Realtime\ChatHub;
use App\Libraries\Realtime\MessageFeed;
use App\Libraries\Realtime\SocketToken;
use App\Libraries\WebSocket\Connection;
use App\Libraries\WebSocket\Rfc6455;
use App\Libraries\WebSocket\WebSocketServer;
use App\Entities\User;
use Tests\Support\AppTestCase;
use Tests\Support\WsTestClient;

/**
 * Chat en tiempo real: pase firmado de un solo uso, lógica del hub (quién recibe qué), lectura de mensajes nuevos de la
 * base de datos y el recorrido completo mensaje → aviso por WebSocket con sockets reales.
 */
final class RealtimeChatTest extends AppTestCase
{
    private int $now = 1_800_000_000;

    /** @var list<WebSocketServer> */
    private array $servers = [];

    protected function tearDown(): void
    {
        foreach ($this->servers as $server) {
            $server->stop();
        }
        $this->servers = [];
        parent::tearDown();
    }

    private function tokens(string $secret = 'secreto-de-prueba'): SocketToken
    {
        return new SocketToken($secret, fn (): int => $this->now);
    }

    // ---------------------------------------------------------------- Pase firmado

    public function testATokenVerifiesAndCarriesTheUserAndExpiry(): void
    {
        $token  = $this->tokens()->issue(42, 60);
        $claims = $this->tokens()->verify($token);

        $this->assertSame(42, $claims['user_id']);
        $this->assertSame($this->now + 60, $claims['expires']);
        $this->assertSame(16, strlen($claims['jti']));
        $this->assertStringStartsWith('v1.', $token);
    }

    public function testEveryTokenHasItsOwnId(): void
    {
        $this->assertNotSame($this->tokens()->verify($this->tokens()->issue(1))['jti'], $this->tokens()->verify($this->tokens()->issue(1))['jti']);
    }

    public function testExpiredTokensAreRefused(): void
    {
        $token = $this->tokens()->issue(7, 60);

        $this->now += 59;
        $this->assertNotNull($this->tokens()->verify($token));

        $this->now += 2;
        $this->assertNull($this->tokens()->verify($token), 'Pasados los 60 s ya no sirve.');
    }

    public function testTamperedTokensAreRefused(): void
    {
        $token = $this->tokens()->issue(7);
        [$v, $body, $sig] = explode('.', $token);

        // Cambiar el usuario conservando la firma original.
        $forgedBody = rtrim(strtr(base64_encode((string) json_encode(['u' => 1, 'e' => $this->now + 60, 'j' => 'aaaaaaaaaaaaaaaa'])), '+/', '-_'), '=');
        $this->assertNull($this->tokens()->verify("{$v}.{$forgedBody}.{$sig}"));

        $this->assertNull($this->tokens()->verify("{$v}.{$body}." . strrev($sig)));
        $this->assertNull($this->tokens()->verify("v2.{$body}.{$sig}"), 'La versión forma parte de lo firmado.');
        $this->assertNull($this->tokens()->verify("{$body}.{$sig}"));
        $this->assertNull($this->tokens()->verify(''));
        $this->assertNull($this->tokens()->verify('a.b.c'));
        $this->assertNull($this->tokens()->verify(str_repeat('a', 600)));
    }

    public function testATokenSignedWithAnotherKeyIsRefused(): void
    {
        $this->assertNull($this->tokens('otra-clave')->verify($this->tokens()->issue(7)));
    }

    public function testStructurallyValidButWrongPayloadsAreRefused(): void
    {
        $sign = fn (string $body): string => 'v1.' . $body . '.' . rtrim(strtr(base64_encode(hash_hmac('sha256', 'v1.' . $body, 'secreto-de-prueba', true)), '+/', '-_'), '=');
        $enc  = static fn (mixed $payload): string => rtrim(strtr(base64_encode(is_string($payload) ? $payload : (string) json_encode($payload)), '+/', '-_'), '=');

        $this->assertNotNull($this->tokens()->verify($sign($enc(['u' => 5, 'e' => $this->now + 10, 'j' => 'x']))));
        $this->assertNull($this->tokens()->verify($sign($enc(['u' => '5', 'e' => $this->now + 10, 'j' => 'x']))), 'El usuario debe ser un entero.');
        $this->assertNull($this->tokens()->verify($sign($enc(['u' => 0, 'e' => $this->now + 10, 'j' => 'x']))));
        $this->assertNull($this->tokens()->verify($sign($enc(['u' => 5, 'j' => 'x']))));
        $this->assertNull($this->tokens()->verify($sign($enc('esto no es json'))));
        $this->assertNull($this->tokens()->verify($sign($enc([1, 2, 3]))));
    }

    public function testTheAppTokenUsesAKeyDerivedFromTheEncryptionKey(): void
    {
        $token = SocketToken::make()->issue(9);

        $this->assertSame(9, SocketToken::make()->verify($token)['user_id']);
        $this->assertNull((new SocketToken('otra', null))->verify($token));
    }

    // ---------------------------------------------------------------- Hub (sin sockets)

    /** Conexión abierta (como si ya hubiera hecho el saludo). El hub no toca el socket: solo encola. */
    private function connection(int $id): Connection
    {
        $conn        = new Connection($id, fopen('php://memory', 'r+'), '127.0.0.1');
        $conn->state = Connection::OPEN;

        return $conn;
    }

    /** Mensajes de texto que el hub encoló para la conexión. @return list<array<string, mixed>> */
    private function sent(Connection $conn): array
    {
        $raw = $conn->takeOutput();
        $out = [];
        while ($raw !== '') {
            $len   = ord($raw[1]) & 0x7F;
            $out[] = ['opcode' => ord($raw[0]) & 0x0F, 'payload' => substr($raw, 2, $len)];
            $raw   = (string) substr($raw, 2 + $len);
        }

        return array_map(static fn (array $f): array => $f['opcode'] === Rfc6455::OP_TEXT ? (json_decode($f['payload'], true) ?? []) : ['close' => unpack('n', $f['payload'])[1]], $out);
    }

    private function hub(int $maxPerUser = 5): ChatHub
    {
        return new ChatHub($this->tokens(), $maxPerUser);
    }

    private function login(ChatHub $hub, Connection $conn, int $userId): void
    {
        $hub->onOpen($conn);
        $hub->onMessage($conn, (string) json_encode(['t' => 'auth', 'token' => $this->tokens()->issue($userId)]));
    }

    public function testAValidTokenAuthenticatesTheConnection(): void
    {
        $hub  = $this->hub();
        $conn = $this->connection(1);

        $this->login($hub, $conn, 10);

        $this->assertSame([['t' => 'ready']], $this->sent($conn));
        $this->assertSame(1, $hub->userCount());
        $this->assertSame(1, $hub->connectionCount());
    }

    public function testBadOrReusedTokensCloseTheConnection(): void
    {
        $hub = $this->hub();

        $bad = $this->connection(1);
        $hub->onOpen($bad);
        $hub->onMessage($bad, '{"t":"auth","token":"basura"}');
        $this->assertSame([['t' => 'error', 'code' => 'auth'], ['close' => ChatHub::CLOSE_UNAUTHORIZED]], $this->sent($bad));

        // Un pase solo se acepta una vez: si alguien lo copió de un registro, ya no sirve.
        $token = $this->tokens()->issue(10);
        $first = $this->connection(2);
        $hub->onOpen($first);
        $hub->onMessage($first, (string) json_encode(['t' => 'auth', 'token' => $token]));
        $this->assertSame([['t' => 'ready']], $this->sent($first));

        $replay = $this->connection(3);
        $hub->onOpen($replay);
        $hub->onMessage($replay, (string) json_encode(['t' => 'auth', 'token' => $token]));
        $this->assertSame([['t' => 'error', 'code' => 'auth'], ['close' => ChatHub::CLOSE_UNAUTHORIZED]], $this->sent($replay));
        $this->assertSame(1, $hub->connectionCount());
    }

    public function testAnythingBeforeAuthenticatingClosesTheConnection(): void
    {
        $hub = $this->hub();

        foreach (['{"t":"ping"}', '{"t":"auth"}', '{"t":"auth","token":5}', '{"t":"msg"}'] as $text) {
            $conn = $this->connection(1);
            $hub->onOpen($conn);
            $hub->onMessage($conn, $text);
            $this->assertSame([['close' => ChatHub::CLOSE_UNAUTHORIZED]], $this->sent($conn), $text);
        }

        foreach (['no es json', '[]', '{"x":1}', '{"t":5}', 'null'] as $text) {
            $conn = $this->connection(2);
            $hub->onOpen($conn);
            $hub->onMessage($conn, $text);
            $this->assertSame([['close' => 1008]], $this->sent($conn), $text);
        }
        $this->assertSame(0, $hub->connectionCount());
    }

    public function testPingGetsPongAndUnknownMessagesAreIgnoredOnceAuthenticated(): void
    {
        $hub  = $this->hub();
        $conn = $this->connection(1);
        $this->login($hub, $conn, 10);
        $this->sent($conn);

        $hub->onMessage($conn, '{"t":"ping"}');
        $hub->onMessage($conn, '{"t":"desconocido"}');

        $this->assertSame([['t' => 'pong']], $this->sent($conn));
    }

    public function testPublishReachesOnlyTheParticipantsAndAllTheirConnections(): void
    {
        $hub = $this->hub();
        [$a1, $a2, $b, $stranger] = [$this->connection(1), $this->connection(2), $this->connection(3), $this->connection(4)];
        $this->login($hub, $a1, 10);
        $this->login($hub, $a2, 10);   // la misma persona con dos pestañas
        $this->login($hub, $b, 20);
        $this->login($hub, $stranger, 99);
        array_map([$this, 'sent'], [$a1, $a2, $b, $stranger]);

        $delivered = $hub->publish(500, 7001, [10, 20]);

        $this->assertSame(3, $delivered);
        $this->assertSame([['t' => 'msg', 'c' => 500, 'id' => 7001]], $this->sent($a1));
        $this->assertSame([['t' => 'msg', 'c' => 500, 'id' => 7001]], $this->sent($a2));
        $this->assertSame([['t' => 'msg', 'c' => 500, 'id' => 7001]], $this->sent($b));
        $this->assertSame([], $this->sent($stranger), 'Quien no participa no se entera ni de que existe.');
    }

    public function testThePushNeverCarriesTheMessageText(): void
    {
        $hub  = $this->hub();
        $conn = $this->connection(1);
        $this->login($hub, $conn, 10);
        $this->sent($conn);

        $hub->publish(1, 2, [10, 10]);   // un usuario repetido no recibe el aviso dos veces

        $messages = $this->sent($conn);
        $this->assertCount(1, $messages);
        $this->assertSame(['t', 'c', 'id'], array_keys($messages[0]));
    }

    public function testPublishToAnOfflineUserIsHarmless(): void
    {
        $this->assertSame(0, $this->hub()->publish(1, 2, [10, 20]));
    }

    public function testClosedConnectionsAreForgotten(): void
    {
        $hub  = $this->hub();
        $conn = $this->connection(1);
        $this->login($hub, $conn, 10);

        $hub->onClose($conn);
        $hub->onClose($conn);   // un segundo cierre no rompe nada

        $this->assertSame(0, $hub->connectionCount());
        $this->assertSame(0, $hub->publish(1, 2, [10]));

        $never = $this->connection(2);
        $hub->onOpen($never);
        $hub->onClose($never);   // nunca llegó a autenticarse
        $this->assertSame(0, $hub->userCount());
    }

    public function testTheOldestConnectionIsClosedWhenAUserOpensTooMany(): void
    {
        $hub   = $this->hub(2);
        $conns = [$this->connection(1), $this->connection(2), $this->connection(3)];
        foreach ($conns as $conn) {
            $this->login($hub, $conn, 10);
        }

        $this->assertSame(2, $hub->connectionCount());
        $this->assertSame([['t' => 'ready'], ['close' => ChatHub::CLOSE_REPLACED]], $this->sent($conns[0]), 'Se cierra la más antigua, no la nueva.');
        $this->assertSame([['t' => 'ready']], $this->sent($conns[2]));

        $hub->onClose($conns[0]);   // el servidor avisa del cierre: no debe romper el registro
        $this->assertSame(2, $hub->connectionCount());
    }

    public function testSweepClosesConnectionsThatNeverAuthenticate(): void
    {
        $hub    = $this->hub();
        $silent = $this->connection(1);
        $hub->onOpen($silent);
        $silent->connectedAt -= 10;

        $fresh = $this->connection(2);
        $hub->onOpen($fresh);

        $authed = $this->connection(3);
        $this->login($hub, $authed, 10);
        $authed->connectedAt -= 10;
        $authed->takeOutput();

        $hub->sweep([$silent, $fresh, $authed]);

        $this->assertSame([['close' => ChatHub::CLOSE_UNAUTHORIZED]], $this->sent($silent));
        $this->assertSame([], $this->sent($fresh), 'Todavía tiene tiempo.');
        $this->assertSame([], $this->sent($authed));
    }

    // ---------------------------------------------------------------- Lector de mensajes nuevos

    private function conversation(User $a, User $b): \App\Entities\Conversation
    {
        $result = service('chat')->start($a, $b->id);
        $this->assertTrue($result['ok']);

        return $result['conversation'];
    }

    private function say(\App\Entities\Conversation $conv, User $from, string $text = 'Hola, ¿sigue disponible?'): int
    {
        $result = service('chat')->send($conv, $from, 'text', ['body' => $text]);
        $this->assertTrue($result['ok'], (string) ($result['error'] ?? ''));

        return (int) $result['message']['id'];
    }

    public function testTheFeedStartsAtTheLatestMessageAndOnlyReportsNewOnes(): void
    {
        $a    = $this->makeUser();
        $b    = $this->makeUser();
        $conv = $this->conversation($a, $b);
        $this->say($conv, $a, 'Mensaje antiguo');

        $feed = new MessageFeed();
        $feed->startAtLatest();
        $this->assertSame([], $feed->fetchNew(), 'Al arrancar no se reenvía la historia.');

        $new = $this->say($conv, $b, 'Mensaje nuevo');
        $events = $feed->fetchNew();

        $this->assertCount(1, $events);
        $this->assertSame($new, $events[0]['message_id']);
        $this->assertSame($conv->id, $events[0]['conversation_id']);
        $this->assertSame($b->id, $events[0]['sender_id']);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $events[0]['users']);

        $this->assertSame([], $feed->fetchNew(), 'Cada mensaje se informa una sola vez.');
    }

    public function testTheFeedReportsEveryTypeOfMessageInOrder(): void
    {
        $a    = $this->makeUser();
        $b    = $this->makeUser();
        $conv = $this->conversation($a, $b);

        $feed = new MessageFeed();
        $feed->startAtLatest();

        $ids = [$this->say($conv, $a, 'uno'), $this->say($conv, $b, 'dos')];
        $offer = service('chat')->send($conv, $a, 'offer', ['amount' => 5000, 'currency' => 'CLP']);
        $this->assertTrue($offer['ok']);
        $ids[] = (int) $offer['message']['id'];

        $this->assertSame($ids, array_column($feed->fetchNew(), 'message_id'));
    }

    public function testAMessageCommittedOutOfOrderIsNotLost(): void
    {
        $a    = $this->makeUser();
        $b    = $this->makeUser();
        $conv = $this->conversation($a, $b);

        $feed = new MessageFeed(lookback: 50);
        $feed->startAtLatest();
        $base = $feed->watermark();

        // El mensaje con id mayor se confirma antes que el de id menor (dos transacciones concurrentes).
        $insert = static fn (int $id) => db_connect()->table('messages')->insert([
            'id' => $id, 'conversation_id' => $conv->id, 'sender_id' => $a->id, 'type' => 'text', 'body' => "m{$id}", 'created_at' => now_db(),
        ]);

        $insert($base + 11);
        $this->assertSame([$base + 11], array_column($feed->fetchNew(), 'message_id'));

        $insert($base + 10);   // llega tarde
        $this->assertSame([$base + 10], array_column($feed->fetchNew(), 'message_id'), 'La ventana de repaso lo recupera.');
        $this->assertSame([], $feed->fetchNew());
    }

    public function testTheFeedWatermarkAdvancesAndTheSeenListStaysBounded(): void
    {
        $a    = $this->makeUser();
        $b    = $this->makeUser();
        $conv = $this->conversation($a, $b);
        $feed = new MessageFeed(lookback: 5);
        $feed->startAtLatest();

        for ($i = 0; $i < 20; $i++) {
            $this->say($conv, $i % 2 === 0 ? $a : $b, "m{$i}");
            $this->assertCount(1, $feed->fetchNew());
        }

        $seen = (new \ReflectionProperty($feed, 'seen'))->getValue($feed);
        $this->assertLessThanOrEqual(6, count($seen), 'No crece sin límite en un proceso que corre semanas.');
    }

    // ---------------------------------------------------------------- Recorrido completo

    /**
     * Servidor real + hub + lector, con clientes WebSocket reales dentro del mismo proceso.
     *
     * @return array{WebSocketServer, ChatHub, MessageFeed}
     */
    private function realtime(): array
    {
        $hub    = new ChatHub(SocketToken::make());
        $server = new WebSocketServer('tcp://127.0.0.1:0', ['allowed_origins' => ['http://localhost:8090']]);
        $server->listen();
        $server->onOpen    = static fn (Connection $c) => $hub->onOpen($c);
        $server->onMessage = static fn (Connection $c, string $t) => $hub->onMessage($c, $t);
        $server->onClose   = static fn (Connection $c) => $hub->onClose($c);
        $this->servers[]   = $server;

        $feed = new MessageFeed();
        $feed->startAtLatest();

        return [$server, $hub, $feed];
    }

    private function connectClient(WebSocketServer $server, int $userId, ?string $token = null): WsTestClient
    {
        $client = new WsTestClient($server->port());
        $client->upgrade('/ws', ['Origin' => 'http://localhost:8090']);
        $this->assertTrue(WsTestClient::until($server, [$client], fn () => str_contains($client->buffer, "\r\n\r\n")));
        $this->assertSame(101, $client->http()['status']);

        $client->send((string) json_encode(['t' => 'auth', 'token' => $token ?? SocketToken::make()->issue($userId)]));

        return $client;
    }

    /** @return list<array<string, mixed>> */
    private function pushes(WsTestClient $client): array
    {
        $texts = array_filter($client->frames(), static fn (array $f): bool => $f['opcode'] === Rfc6455::OP_TEXT);

        return array_values(array_map(static fn (array $f): array => json_decode($f['payload'], true), $texts));
    }

    public function testAMessageSentThroughTheChatServiceIsPushedToBothParticipantsOnly(): void
    {
        [$server, $hub, $feed] = $this->realtime();
        $ana    = $this->makeUser();
        $beto   = $this->makeUser();
        $carlos = $this->makeUser();
        $conv   = $this->conversation($ana, $beto);

        $anaWs    = $this->connectClient($server, $ana->id);
        $betoWs   = $this->connectClient($server, $beto->id);
        $carlosWs = $this->connectClient($server, $carlos->id);
        $all      = [$anaWs, $betoWs, $carlosWs];
        $this->assertTrue(WsTestClient::until($server, $all, fn () => $hub->connectionCount() === 3), 'Los tres se autenticaron.');
        foreach ($all as $client) {
            $this->assertSame([['t' => 'ready']], $this->pushes($client));
        }

        $id = $this->say($conv, $ana);
        foreach ($feed->fetchNew() as $event) {
            $hub->publish($event['conversation_id'], $event['message_id'], $event['users']);
        }

        $got = ['ana' => [], 'beto' => []];
        WsTestClient::until($server, $all, function () use ($anaWs, $betoWs, &$got): bool {
            $got['ana']  = array_merge($got['ana'], $this->pushes($anaWs));
            $got['beto'] = array_merge($got['beto'], $this->pushes($betoWs));

            return $got['ana'] !== [] && $got['beto'] !== [];
        });
        WsTestClient::until($server, $all, fn () => false, 0.1);

        $expected = [['t' => 'msg', 'c' => $conv->id, 'id' => $id]];
        $this->assertSame($expected, $got['beto'], 'El destinatario se entera al instante.');
        $this->assertSame($expected, $got['ana'], 'Y también las otras pestañas de quien escribe.');
        $this->assertSame([], $this->pushes($carlosWs), 'Un tercero no recibe nada.');
    }

    public function testASocketWithAForgedTokenNeverReceivesAnything(): void
    {
        [$server, $hub, $feed] = $this->realtime();
        $ana  = $this->makeUser();
        $beto = $this->makeUser();
        $conv = $this->conversation($ana, $beto);

        $forged = (new SocketToken('clave-que-no-es-la-nuestra'))->issue($beto->id);
        $evil   = $this->connectClient($server, $beto->id, $forged);

        $closed = WsTestClient::until($server, [$evil], fn () => $evil->closedByServer(), 3.0);
        $frames = $this->pushes($evil);

        $this->assertSame(0, $hub->connectionCount());
        $this->say($conv, $ana);
        foreach ($feed->fetchNew() as $event) {
            $this->assertSame(0, $hub->publish($event['conversation_id'], $event['message_id'], $event['users']));
        }
        $this->assertTrue($closed || $frames !== []);
        $this->assertSame('error', $frames[0]['t'] ?? 'error');
    }

    public function testClientHeartbeatKeepsTheSocketAndTheServerAnswers(): void
    {
        [$server, $hub] = $this->realtime();
        $user   = $this->makeUser();
        $client = $this->connectClient($server, $user->id);
        WsTestClient::until($server, [$client], fn () => $hub->connectionCount() === 1);
        $client->frames();

        $client->send('{"t":"ping"}');
        $frames = [];
        WsTestClient::until($server, [$client], function () use ($client, &$frames): bool {
            $frames = array_merge($frames, $this->pushes($client));

            return $frames !== [];
        });

        $this->assertSame([['t' => 'pong']], $frames);
    }

    public function testClosingTheSocketRemovesTheUserFromTheHub(): void
    {
        [$server, $hub] = $this->realtime();
        $user   = $this->makeUser();
        $client = $this->connectClient($server, $user->id);
        $this->assertTrue(WsTestClient::until($server, [$client], fn () => $hub->userCount() === 1));

        fclose($client->socket);

        $this->assertTrue(WsTestClient::until($server, [], fn () => $hub->userCount() === 0, 3.0));
    }
}
