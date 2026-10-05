<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\User;
use App\Libraries\Realtime\SocketToken;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\FeatureTestTrait;
use Config\ContentSecurityPolicy;
use Config\Platform;
use Tests\Support\AppTestCase;

/**
 * Chat en tiempo real por HTTP: pase del WebSocket, configuración que recibe la página y política CSP.
 */
final class ChatRealtimeHttpTest extends AppTestCase
{
    use FeatureTestTrait;

    private const CSRF = 'd1e2f3a4b5c60718293a4b5c6d7e8f90';

    private string $originalUrl = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalUrl = config(Platform::class)->chatWsUrl;
    }

    protected function tearDown(): void
    {
        config(Platform::class)->chatWsUrl = $this->originalUrl;
        Services::reset();
        parent::tearDown();
    }

    private function enable(string $url = 'ws://localhost:8091/ws'): void
    {
        config(Platform::class)->chatWsUrl = $url;
    }

    private function session(?User $user): void
    {
        $this->withSession(($user === null ? [] : ['user_id' => $user->id, 'auth_at' => time() + 1]) + ['csrf_test_name' => self::CSRF]);
        Services::resetSingle('auth');
        Services::resetSingle('security');
    }

    /** @return array<string, mixed> */
    private function json(\CodeIgniter\Test\TestResponse $response): array
    {
        return json_decode((string) $response->response()->getBody(), true) ?? [];
    }

    private function conversationFor(User $user): int
    {
        $other = $this->makeUser();

        return service('chat')->start($user, $other->id)['conversation']->id;
    }

    // ---------------------------------------------------------------- Pase

    public function testTheTokenEndpointNeedsLogin(): void
    {
        $this->enable();
        $this->session(null);

        $response = $this->withHeaders(['Accept' => 'application/json'])->get('/api/chat/token');

        $this->assertSame(401, $response->response()->getStatusCode());
    }

    public function testTheTokenEndpointIsOffWhenRealtimeIsNotConfigured(): void
    {
        $this->enable('');
        $this->session($this->makeUser());

        $response = $this->withHeaders(['Accept' => 'application/json'])->get('/api/chat/token');

        $this->assertSame(404, $response->response()->getStatusCode());
        $this->assertArrayNotHasKey('token', $this->json($response));
    }

    public function testTheTokenBelongsToTheLoggedInUserAndIsNotCacheable(): void
    {
        $this->enable();
        $user = $this->makeUser();
        $this->session($user);

        $response = $this->withHeaders(['Accept' => 'application/json'])->get('/api/chat/token');
        $data     = $this->json($response);

        $this->assertSame(200, $response->response()->getStatusCode());
        $this->assertTrue($data['ok']);
        $this->assertSame(60, $data['ttl']);
        $this->assertSame($user->id, SocketToken::make()->verify($data['token'])['user_id'], 'El pase se emite para quien tiene la sesión, nunca para otro.');
        $this->assertStringContainsString('no-store', $response->response()->getHeaderLine('Cache-Control'));
    }

    public function testEachRequestGetsADifferentToken(): void
    {
        $this->enable();
        $this->session($this->makeUser());

        $first  = $this->json($this->withHeaders(['Accept' => 'application/json'])->get('/api/chat/token'))['token'];
        $second = $this->json($this->withHeaders(['Accept' => 'application/json'])->get('/api/chat/token'))['token'];

        $this->assertNotSame($first, $second);
    }

    // ---------------------------------------------------------------- Página

    private function page(User $user, int $conversationId): string
    {
        $this->session($user);

        return html_entity_decode((string) $this->get('/cuenta/mensajes/' . $conversationId)->response()->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public function testTheConversationPageReceivesTheSocketSettingsWhenEnabled(): void
    {
        $this->enable('wss://yobusco.cl/ws');
        $user = $this->makeUser();
        $html = $this->page($user, $this->conversationFor($user));

        $this->assertStringContainsString("socketUrl: 'wss://yobusco.cl/ws'", $html);
        $this->assertStringContainsString('/api/chat/token', $html);
        $this->assertStringContainsString('pollUrl:', $html, 'El respaldo por consultas sigue ahí.');
    }

    public function testTheConversationPageStaysOnPollingWhenDisabled(): void
    {
        $this->enable('');
        $user = $this->makeUser();
        $html = $this->page($user, $this->conversationFor($user));

        $this->assertStringNotContainsString('socketUrl', $html);
        $this->assertStringNotContainsString('chat/token', $html);
        $this->assertStringContainsString('pollSeconds:', $html);
    }

    // ---------------------------------------------------------------- CSP

    public function testTheCspAllowsTheSocketOriginOnlyWhenConfigured(): void
    {
        $this->enable('');
        $this->assertSame('self', (new ContentSecurityPolicy())->connectSrc);

        $this->enable('ws://localhost:8091/ws');
        $this->assertSame(['self', 'ws://localhost:8091'], (new ContentSecurityPolicy())->connectSrc);

        $this->enable('wss://yobusco.cl/ws');
        $this->assertSame(['self', 'wss://yobusco.cl'], (new ContentSecurityPolicy())->connectSrc);
    }

    public function testTheCspIgnoresAnythingThatIsNotAWebSocketUrl(): void
    {
        foreach (['https://evil.example/ws', 'javascript:alert(1)', 'ws://', 'no es una url', 'ftp://x.example/'] as $bad) {
            $this->enable($bad);
            $this->assertSame('self', (new ContentSecurityPolicy())->connectSrc, $bad);
        }
    }
}
