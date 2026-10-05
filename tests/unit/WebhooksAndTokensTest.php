<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Entities\User;
use App\Enums\ListingType;
use App\Models\WebhookEndpointModel;
use App\Services\WebhookService;
use CodeIgniter\Config\Services;
use Tests\Support\AppTestCase;
use Tests\Support\FakeHttpClient;

/**
 * Tokens personales de la API y webhooks salientes: gestión, seguridad (SSRF, firma, secretos), entrega con
 * reintentos y los eventos que los disparan.
 */
final class WebhooksAndTokensTest extends AppTestCase
{
    private FakeHttpClient $http;

    protected function setUp(): void
    {
        parent::setUp();

        $this->http = new FakeHttpClient();
        Services::injectMock('pinnedHttp', $this->http);
        // Un DNS de mentira: cada nombre resuelve a lo que diga el mapa (por defecto, una IP pública).
        Services::injectMock('webhooks', $this->webhooks());
    }

    protected function tearDown(): void
    {
        Services::reset();
        parent::tearDown();
    }

    /** @param array<string, list<string>> $dns */
    private function webhooks(array $dns = []): WebhookService
    {
        return new WebhookService(static fn (string $host): array => $dns[$host] ?? ['93.184.216.34']);
    }

    /** Usuario con un plan que incluye API. */
    private function apiUser(string $role = 'USER'): User
    {
        $user = $this->makeUser([], $role);
        service('plans')->activate($user->id, service('plans')->find('business_plus'), 'monthly', 'test', null, 0);

        return $user;
    }

    // ---------------------------------------------------------------- Tokens

    public function testTokensNeedAPlanWithApiAccess(): void
    {
        $free = $this->makeUser();

        $this->assertFalse(service('apiTokens')->create($free, 'Mi CRM')['ok']);
        $this->assertFalse(service('apiTokens')->canUse($free->id));
        $this->assertTrue(service('apiTokens')->create($this->apiUser(), 'Mi CRM')['ok']);
    }

    public function testTheTokenIsShownOnceAndOnlyItsHashIsStored(): void
    {
        $user   = $this->apiUser();
        $result = service('apiTokens')->create($user, 'Inventario', 'write', 30);

        $this->assertTrue($result['ok']);
        $this->assertMatchesRegularExpression('/^ybk_[a-f0-9]{48}$/', $result['token']);

        $row = db_connect()->table('api_tokens')->where('id', $result['id'])->get()->getRowArray();
        $this->assertSame(hash('sha256', $result['token']), $row['token_hash']);
        $this->assertStringNotContainsString($result['token'], json_encode($row), 'El token completo nunca se guarda.');
        $this->assertSame(substr($result['token'], 0, 12), $row['token_prefix']);
        $this->assertSame('write', $row['scope']);
        $this->assertNotNull($row['expires_at']);
    }

    public function testCreationValidatesNameScopeAndTheLimitOfActiveTokens(): void
    {
        $user = $this->apiUser();
        $svc  = service('apiTokens');

        $this->assertFalse($svc->create($user, 'x')['ok'], 'Nombre muy corto');
        $this->assertFalse($svc->create($user, 'CRM', 'admin')['ok'], 'Ámbito inventado');

        for ($i = 0; $i < \App\Services\ApiTokenService::MAX_ACTIVE_PER_USER; $i++) {
            $this->assertTrue($svc->create($user, "Token {$i}")['ok']);
        }
        $this->assertFalse($svc->create($user, 'Uno más')['ok']);

        $first = $svc->forUser($user->id)[0];
        $this->assertTrue($svc->revoke($user->id, (int) $first['id']));
        $this->assertTrue($svc->create($user, 'Uno más')['ok'], 'Al revocar queda cupo.');
    }

    public function testAuthenticationRejectsBadMissingRevokedAndExpiredTokens(): void
    {
        $user  = $this->apiUser();
        $svc   = service('apiTokens');
        $good  = $svc->create($user, 'Bueno');
        $gone  = $svc->create($user, 'Revocado');
        $old   = $svc->create($user, 'Vencido', 'read', 1);
        $svc->revoke($user->id, $gone['id']);
        db_connect()->table('api_tokens')->where('id', $old['id'])->update(['expires_at' => now_db(-60)]);

        $this->assertTrue($svc->authenticate('Bearer ' . $good['token'])['ok']);
        $this->assertTrue($svc->authenticate('bearer   ' . $good['token'])['ok'], 'Mayúsculas y espacios extra.');

        foreach (['', 'Basic abc', 'Bearer', 'Bearer ' . $gone['token'], 'Bearer ' . $old['token'], 'Bearer ybk_' . str_repeat('0', 48), 'Bearer ' . substr($good['token'], 0, 20), "Bearer {$good['token']}'--"] as $header) {
            $result = $svc->authenticate($header);
            $this->assertFalse($result['ok'], $header);
            $this->assertSame(401, $result['status'], $header);
        }
    }

    public function testTheTokenStopsWorkingWhenThePlanNoLongerIncludesTheApi(): void
    {
        $user  = $this->apiUser();
        $token = service('apiTokens')->create($user, 'CRM')['token'];
        $this->assertTrue(service('apiTokens')->authenticate('Bearer ' . $token)['ok']);

        db_connect()->table('subscriptions')->where('user_id', $user->id)->delete();

        $result = service('apiTokens')->authenticate('Bearer ' . $token);
        $this->assertFalse($result['ok']);
        $this->assertSame(403, $result['status']);
        $this->assertSame('plan_required', $result['code']);
    }

    public function testSuspendedOwnersLoseAccess(): void
    {
        $user  = $this->apiUser();
        $token = service('apiTokens')->create($user, 'CRM')['token'];
        db_connect()->table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $this->assertSame('account_inactive', service('apiTokens')->authenticate('Bearer ' . $token)['code']);
    }

    public function testScopeControlsWhichMethodsAreAllowed(): void
    {
        $svc = service('apiTokens');

        foreach (['GET', 'HEAD', 'get'] as $method) {
            $this->assertTrue($svc->allows(['scope' => 'read'], $method), $method);
        }
        foreach (['POST', 'PATCH', 'PUT', 'DELETE'] as $method) {
            $this->assertFalse($svc->allows(['scope' => 'read'], $method), $method);
            $this->assertTrue($svc->allows(['scope' => 'write'], $method), $method);
        }
    }

    public function testOnlyTheOwnerCanRevokeAToken(): void
    {
        $owner = $this->apiUser();
        $other = $this->apiUser();
        $token = service('apiTokens')->create($owner, 'CRM');

        $this->assertFalse(service('apiTokens')->revoke($other->id, $token['id']));
        $this->assertTrue(service('apiTokens')->authenticate('Bearer ' . $token['token'])['ok']);
        $this->assertTrue(service('apiTokens')->revoke($owner->id, $token['id']));
        $this->assertFalse(service('apiTokens')->authenticate('Bearer ' . $token['token'])['ok']);
    }

    // ---------------------------------------------------------------- URLs seguras (SSRF)

    public function testWebhookUrlsMustBePublic(): void
    {
        $dns = [
            'interno.example.test' => ['10.0.0.5'], 'local.example.test' => ['127.0.0.1'], 'metadata.example.test' => ['169.254.169.254'],
            'mixto.example.test' => ['93.184.216.34', '192.168.1.10'], 'cgnat.example.test' => ['100.64.0.7'], 'inexistente.example.test' => [],
            'publico.example.test' => ['93.184.216.34'],
        ];
        $svc = $this->webhooks($dns);

        $this->assertNull($svc->validateUrl('https://publico.example.test/hooks'));
        $this->assertNull($svc->validateUrl('https://93.184.216.34:8443/x'), 'IP pública literal con puerto');

        foreach ([
            'https://interno.example.test/x', 'https://local.example.test/x', 'https://metadata.example.test/latest/meta-data', 'https://mixto.example.test/x',
            'https://cgnat.example.test/x', 'https://inexistente.example.test/x',
            'https://127.0.0.1/x', 'https://10.1.2.3/x', 'https://172.16.0.1/x', 'https://192.168.0.1/x', 'https://169.254.169.254/', 'https://0.0.0.0/', 'https://[::1]/x',
            'ftp://publico.example.test/x', 'javascript:alert(1)', 'file:///etc/passwd', 'https://user:clave@publico.example.test/x', 'https:///x', 'publico.example.test/x', '',
            'https://publico.example.test:99999/x', 'https://publico.example.test/' . str_repeat('a', 500),
        ] as $url) {
            $this->assertNotNull($svc->validateUrl($url), $url);
        }
    }

    // ---------------------------------------------------------------- Gestión de destinos

    public function testRegisteringNeedsThePlanAValidUrlAndKnownEvents(): void
    {
        $free = $this->makeUser();
        $this->assertFalse($this->webhooks()->register($free, 'https://hooks.example.test/a', ['listing.published'])['ok']);

        $user = $this->apiUser();
        $svc  = $this->webhooks();
        $this->assertFalse($svc->register($user, 'https://hooks.example.test/a', [])['ok'], 'Sin eventos');
        $this->assertFalse($svc->register($user, 'https://hooks.example.test/a', ['evento.inventado'])['ok']);

        $ok = $svc->register($user, 'https://hooks.example.test/a', ['listing.published', 'evento.inventado', 'quote.received']);
        $this->assertTrue($ok['ok']);
        $this->assertSame(['listing.published', 'quote.received'], model(WebhookEndpointModel::class)->find($ok['id'])['events'], 'Solo eventos conocidos.');
    }

    public function testTheSigningSecretIsShownOnceAndStoredEncrypted(): void
    {
        $user   = $this->apiUser();
        $result = $this->webhooks()->register($user, 'https://hooks.example.test/a', ['quote.received']);

        $this->assertMatchesRegularExpression('/^whsec_[a-f0-9]{48}$/', $result['secret']);
        $stored = (string) db_connect()->table('webhook_endpoints')->where('id', $result['id'])->get()->getRow('secret_encrypted');
        $this->assertNotEmpty($stored);
        $this->assertStringNotContainsString($result['secret'], $stored);
        $this->assertStringNotContainsString(substr($result['secret'], 6, 20), $stored);
    }

    public function testEndpointsAreLimitedPerUserAndIsolatedBetweenUsers(): void
    {
        $user  = $this->apiUser();
        $other = $this->apiUser();
        $svc   = $this->webhooks();

        for ($i = 0; $i < WebhookService::MAX_ENDPOINTS; $i++) {
            $this->assertTrue($svc->register($user, "https://hooks.example.test/{$i}", ['quote.received'])['ok']);
        }
        $this->assertFalse($svc->register($user, 'https://hooks.example.test/extra', ['quote.received'])['ok']);

        $theirs = $svc->endpointsFor($user->id)[0];
        $this->assertFalse($svc->delete($other->id, (int) $theirs['id']), 'Otro usuario no puede borrarlo.');
        $this->assertNull($svc->rotateSecret($other->id, (int) $theirs['id']));
        $this->assertSame([], $svc->deliveriesFor($other->id, (int) $theirs['id']));
        $this->assertTrue($svc->delete($user->id, (int) $theirs['id']));
    }

    // ---------------------------------------------------------------- Entrega

    /** @return array{0: User, 1: string, 2: int} usuario, secreto y id del destino */
    private function subscribed(array $events = ['quote.received', 'listing.published', 'message.received']): array
    {
        $user   = $this->apiUser();
        $result = $this->webhooks()->register($user, 'https://hooks.example.test/yobusco', $events);

        return [$user, $result['secret'], $result['id']];
    }

    public function testDeliverySendsASignedJsonPostPinnedToTheValidatedIp(): void
    {
        [$user, $secret, $endpointId] = $this->subscribed();
        $this->http->queue(200, 'ok');

        $this->assertSame(1, service('webhooks')->dispatch($user->id, 'quote.received', ['quote_id' => 7]));

        $call = $this->http->calls[0];
        $this->assertSame('POST', $call['method']);
        $this->assertSame('https://hooks.example.test/yobusco', $call['url']);
        $this->assertSame(['hooks.example.test:443:93.184.216.34'], $call['options']['resolve'], 'La conexión se fija a la IP validada.');

        $headers = $call['options']['headers'];
        $this->assertSame('application/json', $headers['Content-Type']);
        $this->assertSame('quote.received', $headers['X-YoBusco-Event']);

        $body = json_decode($call['options']['body'], true);
        $this->assertSame('quote.received', $body['type']);
        $this->assertSame(['quote_id' => 7], $body['data']);
        $this->assertSame($body['id'], $headers['X-YoBusco-Delivery']);

        // El receptor puede verificar la firma con su secreto.
        preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $headers['X-YoBusco-Signature'], $m);
        $this->assertNotEmpty($m, 'Formato t=…,v1=…');
        $this->assertSame(hash_hmac('sha256', $m[1] . '.' . $call['options']['body'], $secret), $m[2]);
        $this->assertLessThanOrEqual(5, abs(time() - (int) $m[1]));

        $delivery = db_connect()->table('webhook_deliveries')->get()->getRowArray();
        $this->assertSame(['delivered', 1, 200], [$delivery['status'], (int) $delivery['attempts'], (int) $delivery['response_status']]);
        $this->assertSame(0, (int) db_connect()->table('webhook_endpoints')->where('id', $endpointId)->get()->getRow('consecutive_failures'));
    }

    public function testOnlySubscribedActiveEndpointsOfTheEventOwnerReceiveIt(): void
    {
        [$user] = $this->subscribed(['listing.published']);
        [$other] = $this->subscribed(['quote.received']);
        $this->http->queue(200, 'ok')->queue(200, 'ok');

        $this->assertSame(0, service('webhooks')->dispatch($user->id, 'quote.received', []), 'No suscrito a ese evento.');
        $this->assertSame(0, service('webhooks')->dispatch($user->id, 'evento.raro', []), 'Evento desconocido.');
        $this->assertSame(1, service('webhooks')->dispatch($other->id, 'quote.received', []), 'Solo al dueño del evento.');
        $this->assertCount(1, $this->http->calls);

        db_connect()->table('webhook_endpoints')->where('user_id', $other->id)->update(['is_active' => 0]);
        $this->assertSame(0, service('webhooks')->dispatch($other->id, 'quote.received', []), 'Desactivado.');
    }

    public function testFailedDeliveriesAreRetriedThenMarkedFailed(): void
    {
        [$user] = $this->subscribed();
        $svc    = service('webhooks');
        $this->http->queue(500, 'Internal Server Error')->queue(502, 'Bad Gateway')->queue(503, 'Unavailable');

        $svc->dispatch($user->id, 'quote.received', ['quote_id' => 1]);   // cola "sync": un intento y sin reintento automático
        $id = (int) db_connect()->table('webhook_deliveries')->get()->getRow('id');
        $row = static fn (): array => db_connect()->table('webhook_deliveries')->where('id', $id)->get()->getRowArray();
        $this->assertSame(['failed', 1, 500], [$row()['status'], (int) $row()['attempts'], (int) $row()['response_status']], 'Con cola sync el primer fallo es definitivo.');

        // Con cola real (database) se reintenta hasta queueMaxAttempts.
        platform()->queueDriver = 'database';
        db_connect()->table('webhook_deliveries')->where('id', $id)->update(['status' => 'pending', 'attempts' => 0]);
        for ($attempt = 1; $attempt <= platform()->queueMaxAttempts; $attempt++) {
            try {
                $svc->deliver($id);
                $this->fail('Debió lanzar excepción para que la cola reintente.');
            } catch (\RuntimeException) {
            }
            $this->assertSame($attempt < platform()->queueMaxAttempts ? 'pending' : 'failed', $row()['status'], "tras el intento {$attempt}");
        }
        $this->assertSame(platform()->queueMaxAttempts, (int) $row()['attempts']);
        platform()->queueDriver = 'sync';

        $callsBefore = count($this->http->calls);
        $svc->deliver($id);   // ya terminado: no hace nada
        $this->assertCount($callsBefore, $this->http->calls, 'No se vuelve a llamar tras el estado final.');
        $this->assertSame(1 + (int) platform()->queueMaxAttempts, $callsBefore, '1 intento con cola sync + los de la cola real.');
    }

    public function testRedirectsAreNotFollowedAndCountAsFailures(): void
    {
        [$user] = $this->subscribed();
        $this->http->queue(301, '');

        service('webhooks')->dispatch($user->id, 'quote.received', []);

        $this->assertFalse($this->http->calls[0]['options']['allow_redirects'] ?? true, 'allow_redirects desactivado');
        $this->assertSame('failed', db_connect()->table('webhook_deliveries')->get()->getRow('status'));
    }

    public function testADnsChangeToAnInternalAddressBlocksTheDelivery(): void
    {
        [$user] = $this->subscribed();
        // El nombre era público al registrar; ahora resuelve a una IP interna (DNS rebinding).
        Services::injectMock('webhooks', $this->webhooks(['hooks.example.test' => ['127.0.0.1']]));

        service('webhooks')->dispatch($user->id, 'quote.received', []);

        $this->assertSame([], $this->http->calls, 'No se hace ninguna petición.');
        $delivery = db_connect()->table('webhook_deliveries')->get()->getRowArray();
        $this->assertSame('failed', $delivery['status']);
        $this->assertStringContainsString('pública', (string) $delivery['response_excerpt']);
    }

    public function testRotatingTheSecretChangesTheSignature(): void
    {
        [$user, $old, $endpointId] = $this->subscribed();
        $new = service('webhooks')->rotateSecret($user->id, $endpointId);
        $this->http->queue(200, 'ok');

        service('webhooks')->dispatch($user->id, 'quote.received', []);

        $call = $this->http->calls[0];
        preg_match('/v1=([0-9a-f]{64})$/', $call['options']['headers']['X-YoBusco-Signature'], $m);
        $t = (int) explode(',', explode('=', $call['options']['headers']['X-YoBusco-Signature'], 2)[1])[0];
        $this->assertNotSame($old, $new);
        $this->assertSame(WebhookService::signature($new, $t, $call['options']['body']), $m[1]);
        $this->assertNotSame(WebhookService::signature($old, $t, $call['options']['body']), $m[1]);
    }

    public function testRepeatedFailuresDisableTheEndpointAndWarnTheOwner(): void
    {
        [$user, , $endpointId] = $this->subscribed();
        db_connect()->table('webhook_endpoints')->where('id', $endpointId)->update(['consecutive_failures' => WebhookService::DISABLE_AFTER - 1]);
        $this->http->queue(500, 'error');

        service('webhooks')->dispatch($user->id, 'quote.received', []);

        $endpoint = model(WebhookEndpointModel::class)->find($endpointId);
        $this->assertSame(0, (int) $endpoint['is_active']);
        $this->assertNotNull($endpoint['disabled_at']);
        $this->assertSame(1, db_connect()->table('notifications')->where(['user_id' => $user->id, 'type' => 'security'])->like('title', 'webhook')->countAllResults());

        $this->assertTrue(service('webhooks')->reactivate($user->id, $endpointId)['ok']);
        $this->assertSame(1, (int) model(WebhookEndpointModel::class)->find($endpointId)['is_active']);
    }

    public function testAnOutageWhileQueueingNeverBreaksTheOriginatingOperation(): void
    {
        [$user] = $this->subscribed();
        Services::injectMock('queue', new class () extends \App\Services\QueueService {
            public function dispatch(string $jobClass, array $payload = [], string $queue = 'default', int $delaySeconds = 0): int
            {
                throw new \RuntimeException('La cola no responde');
            }
        });

        $this->assertSame(0, service('webhooks')->dispatch($user->id, 'quote.received', []), 'dispatch() no lanza excepciones.');
    }

    // ---------------------------------------------------------------- Eventos reales

    public function testPublishingAListingNotifiesTheOwnersWebhook(): void
    {
        [$user] = $this->subscribed(['listing.published']);
        $this->http->queue(200, 'ok');
        $listing = $this->makeListing($user, ['title' => 'Bicicleta de montaña aro 29', 'status' => 'draft']);

        service('listings')->publish($listing, $user->id);

        $body = json_decode($this->http->calls[0]['options']['body'], true);
        $this->assertSame('listing.published', $body['type']);
        $this->assertSame($listing->id, $body['data']['listing']['id']);
        $this->assertStringContainsString('publicacion/', $body['data']['listing']['url']);
    }

    public function testRejectingAListingNotifiesTheOwnersWebhookWithTheReason(): void
    {
        $owner = $this->apiUser();
        service('webhooks')->register($owner, 'https://hooks.example.test/yobusco', ['listing.rejected']);
        $this->http->queue(200, 'ok');
        $listing = $this->makeListing($owner);

        service('listings')->reject($listing, 'Contiene datos de contacto externos', null, false);

        $body = json_decode($this->http->calls[0]['options']['body'], true);
        $this->assertSame('listing.rejected', $body['type']);
        $this->assertSame('Contiene datos de contacto externos', $body['data']['reason']);
    }

    public function testReceivingAQuoteNotifiesTheRequestersWebhook(): void
    {
        $requester = $this->apiUser();
        service('webhooks')->register($requester, 'https://hooks.example.test/yobusco', ['quote.received']);
        $this->http->queue(200, 'ok');

        $services = service('categories')->category('servicios');
        $request  = $this->makeListing($requester, ['title' => 'Busco electricista para instalar tablero', 'price' => null, 'price_mode' => 'on_request', 'category_id' => (int) $services['id'], 'subcategory_id' => (int) $services['subs'][0]['id']], ListingType::REQUEST);
        model(\App\Models\RequestModel::class)->insert(['listing_id' => $request->id, 'target_kind' => 'service', 'budget_min' => 100000, 'budget_max' => 300000, 'budget_currency' => 'CLP', 'urgency' => 'normal', 'request_state' => 'open'], false);
        $pro = $this->makeUser([], 'PROFESSIONAL');

        $this->assertTrue(service('quotes')->send($pro, $request, ['price' => '150.000', 'description' => 'Puedo instalar el tablero con materiales certificados y garantía de seis meses.'])['ok']);

        $body = json_decode($this->http->calls[0]['options']['body'], true);
        $this->assertSame('quote.received', $body['type']);
        $this->assertSame($request->id, $body['data']['request']['id']);
        $this->assertEquals(150000, $body['data']['price']);
        $this->assertStringNotContainsString($pro->email, $this->http->calls[0]['options']['body'], 'No se filtra el correo del profesional.');
    }

    public function testReceivingAMessageNotifiesTheRecipientsWebhookForEveryMessage(): void
    {
        $recipient = $this->apiUser();
        service('webhooks')->register($recipient, 'https://hooks.example.test/yobusco', ['message.received']);
        $this->http->queue(200, 'ok')->queue(200, 'ok');
        $sender  = $this->makeUser(['first_name' => 'Camila', 'last_name' => 'Rojas']);
        $listing = $this->makeListing($recipient);

        $conversation = service('chat')->start($sender, $recipient->id, $listing)['conversation'];
        service('chat')->send($conversation, $sender, 'text', ['body' => 'Hola, ¿sigue disponible?']);
        service('chat')->send($conversation, $sender, 'text', ['body' => 'Te escribo por la bicicleta']);

        $this->assertCount(2, $this->http->calls, 'Un webhook por mensaje, aunque el aviso en la plataforma sea uno por ráfaga.');
        $body = json_decode($this->http->calls[0]['options']['body'], true);
        $this->assertSame('Hola, ¿sigue disponible?', $body['data']['text']);
        $this->assertSame($conversation->id, $body['data']['conversation_id']);
        $this->assertStringContainsString('Camila', $body['data']['from']);
        $this->assertStringNotContainsString($sender->email, $this->http->calls[0]['options']['body']);
    }
}
