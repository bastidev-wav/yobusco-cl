<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\User;
use App\Services\WebhookService;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Tests\Support\AppTestCase;
use Tests\Support\FakeHttpClient;

/**
 * Página "API e integraciones" de la cuenta: tokens y webhooks (con CSRF, sesión y las reglas de plan).
 */
final class ApiAccountHttpTest extends AppTestCase
{
    use FeatureTestTrait;

    private const CSRF = 'd1e2f3a4b5c60718293a4b5c6d7e8f90';

    protected function tearDown(): void
    {
        Services::reset();
        parent::tearDown();
    }

    private function session(?User $user = null, array $flash = []): void
    {
        $this->withSession(($user === null ? [] : ['user_id' => $user->id, 'auth_at' => time() + 1]) + $flash + ['csrf_test_name' => self::CSRF]);
        Services::resetSingle('auth');
        Services::resetSingle('security');
    }

    private function submit(string $uri, array $params = []): TestResponse
    {
        return $this->call('post', $uri, $params + ['csrf_test_name' => self::CSRF]);
    }

    private function raw(TestResponse $response): string
    {
        return html_entity_decode((string) $response->response()->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function apiUser(): User
    {
        $user = $this->makeUser();
        service('plans')->activate($user->id, service('plans')->find('business_plus'), 'monthly', 'test', null, 0);

        return $user;
    }

    public function testThePageNeedsLogin(): void
    {
        $this->session();
        $response = $this->get('/cuenta/api');

        $this->assertTrue($response->isRedirect());
        $this->assertStringContainsString('ingresar', (string) $response->getRedirectUrl());
    }

    public function testPlansWithoutApiAccessSeeAnUpsellAndCannotCreateTokens(): void
    {
        $free = $this->makeUser();

        $this->session($free);
        $html = $this->raw($this->get('/cuenta/api'));
        $this->assertStringContainsString('no está incluido en tu plan', $html);
        $this->assertStringNotContainsString('Crear token', $html);

        $this->session($free);
        $this->submit('/cuenta/api/tokens', ['name' => 'Mi CRM', 'scope' => 'read']);
        $this->assertSame(0, db_connect()->table('api_tokens')->countAllResults());
    }

    public function testEligiblePlansCanCreateAndRevokeTokens(): void
    {
        $user = $this->apiUser();

        $this->session($user);
        $this->assertStringContainsString('Crear token', $this->raw($this->get('/cuenta/api')));

        $this->session($user);
        $created = $this->submit('/cuenta/api/tokens', ['name' => 'Mi CRM', 'scope' => 'write', 'expires_days' => '30']);
        $this->assertTrue($created->isRedirect());

        $row = db_connect()->table('api_tokens')->where('user_id', $user->id)->get()->getRowArray();
        $this->assertSame(['Mi CRM', 'write'], [$row['name'], $row['scope']]);
        $this->assertNotNull($row['expires_at']);
        $token = (string) session()->getFlashdata('api_token_new');
        $this->assertSame(hash('sha256', $token), $row['token_hash'], 'El token recién creado se entrega por flash (una sola vez).');

        $this->session($user);
        $this->assertStringContainsString('Mi CRM', $this->raw($this->get('/cuenta/api')));
        $this->assertStringNotContainsString($row['token_hash'], $this->raw($this->get('/cuenta/api')));

        $this->session($user);
        $this->submit('/cuenta/api/tokens/' . $row['id'] . '/revocar');
        $this->assertNotNull(db_connect()->table('api_tokens')->where('id', $row['id'])->get()->getRow('revoked_at'));
    }

    public function testOneAccountCannotRevokeAnotherAccountsToken(): void
    {
        $owner = $this->apiUser();
        $other = $this->apiUser();
        $token = service('apiTokens')->create($owner, 'CRM');

        $this->session($other);
        $this->submit('/cuenta/api/tokens/' . $token['id'] . '/revocar');

        $this->assertNull(db_connect()->table('api_tokens')->where('id', $token['id'])->get()->getRow('revoked_at'));
    }

    public function testWebhookEndpointsCanBeCreatedTestedRotatedAndDeleted(): void
    {
        $http = new FakeHttpClient();
        Services::injectMock('pinnedHttp', $http);
        Services::injectMock('webhooks', new WebhookService(static fn (): array => ['93.184.216.34']));
        $user = $this->apiUser();

        $this->session($user);
        $this->submit('/cuenta/api/webhooks', ['url' => 'https://hooks.example.test/yobusco', 'events' => ['listing.published', 'quote.received']]);
        $endpoint = db_connect()->table('webhook_endpoints')->where('user_id', $user->id)->get()->getRowArray();
        $this->assertNotNull($endpoint);
        $flash = session()->getFlashdata('webhook_secret_new');
        $this->assertMatchesRegularExpression('/^whsec_[a-f0-9]{48}$/', $flash['secret']);

        $http->queue(200, 'ok');
        $this->session($user);
        $this->submit('/cuenta/api/webhooks/' . $endpoint['id'] . '/probar');
        $this->assertCount(1, $http->calls);
        $this->assertSame('ping', json_decode($http->calls[0]['options']['body'], true)['type']);

        $this->session($user);
        $this->submit('/cuenta/api/webhooks/' . $endpoint['id'] . '/secreto');
        $this->assertNotSame($endpoint['secret_encrypted'], db_connect()->table('webhook_endpoints')->where('id', $endpoint['id'])->get()->getRow('secret_encrypted'));

        $this->session($user);
        $html = $this->raw($this->get('/cuenta/api'));
        $this->assertStringContainsString('https://hooks.example.test/yobusco', $html);
        $this->assertStringContainsString('Entregado', $html);

        $this->session($user);
        $this->submit('/cuenta/api/webhooks/' . $endpoint['id'] . '/eliminar');
        $this->assertSame(0, db_connect()->table('webhook_endpoints')->where('user_id', $user->id)->countAllResults());
    }

    public function testInternalUrlsAreRejectedWhenCreatingAWebhook(): void
    {
        Services::injectMock('webhooks', new WebhookService(static fn (): array => ['127.0.0.1']));
        $user = $this->apiUser();

        $this->session($user);
        $this->submit('/cuenta/api/webhooks', ['url' => 'https://parece-publico.example.test/hook', 'events' => ['quote.received']]);

        $this->assertSame(0, db_connect()->table('webhook_endpoints')->countAllResults());
    }

    public function testApiAccountPostsNeedTheCsrfToken(): void
    {
        $this->session($this->apiUser());

        foreach (['/cuenta/api/tokens', '/cuenta/api/webhooks'] as $uri) {
            try {
                $status = (int) $this->call('post', $uri, ['name' => 'x'])->response()->getStatusCode();
            } catch (SecurityException|PageNotFoundException) {
                $status = 403;
            }
            $this->assertSame(403, $status, $uri);
        }
    }
}
