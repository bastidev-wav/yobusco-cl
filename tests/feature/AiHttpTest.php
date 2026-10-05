<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\User;
use App\Enums\ListingType;
use App\Services\Ai\AiCompletion;
use App\Services\Ai\AiException;
use App\Services\Ai\AiProviderInterface;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Tests\Support\AppTestCase;

/**
 * Asistente con IA por HTTP: endpoints JSON (sesión + CSRF), códigos de estado y presencia de los botones en el
 * asistente de publicación y en el formulario de cotización.
 */
final class AiHttpTest extends AppTestCase
{
    use FeatureTestTrait;

    private const CSRF = 'e1f2a3b4c5d60718293a4b5c6d7e8f90';

    protected function tearDown(): void
    {
        Services::reset();
        parent::tearDown();
    }

    private function provider(string|\Throwable $answer, bool $configured = true): void
    {
        Services::injectMock('aiProvider', new class ($answer, $configured) implements AiProviderInterface {
            public function __construct(private string|\Throwable $answer, private readonly bool $configured)
            {
            }

            public function name(): string
            {
                return 'fake';
            }

            public function isConfigured(): bool
            {
                return $this->configured;
            }

            public function complete(string $system, string $userMessage, int $maxTokens): AiCompletion
            {
                if ($this->answer instanceof \Throwable) {
                    throw $this->answer;
                }

                return new AiCompletion($this->answer, 'fake', 100, 50);
            }
        });
        Services::resetSingle('aiAssistant');
    }

    private function goodAnswer(): string
    {
        return (string) json_encode(['titulo' => 'Bicicleta de montaña aro 29 en excelente estado', 'descripcion' => "Bicicleta aro 29 con 21 velocidades y frenos de disco.\n\nLista para usar.", 'etiquetas' => ['bicicleta'], 'faltan' => ['Marca']], JSON_UNESCAPED_UNICODE);
    }

    private function user(string $plan = 'pro'): User
    {
        $user = $this->makeUser();
        if ($plan !== 'free') {
            service('plans')->activate($user->id, service('plans')->find($plan), 'monthly', 'test', null, 0);
        }

        return $user;
    }

    private function session(?User $user): void
    {
        $this->withSession(($user === null ? [] : ['user_id' => $user->id, 'auth_at' => time() + 1]) + ['csrf_test_name' => self::CSRF]);
        Services::resetSingle('auth');
        Services::resetSingle('security');
    }

    private function ajax(string $uri, array $payload, ?User $user): TestResponse
    {
        $this->session($user);
        $this->withHeaders(['X-CSRF-TOKEN' => self::CSRF, 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);
        $this->withBodyFormat('json');

        return $this->call('post', $uri, $payload);
    }

    /** @return array<string, mixed> */
    private function json(TestResponse $response): array
    {
        return json_decode((string) $response->response()->getBody(), true) ?? [];
    }

    private function page(string $uri, User $user): string
    {
        $this->session($user);

        return html_entity_decode((string) $this->get($uri)->response()->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function body(): array
    {
        return ['title' => 'bici de monte aro 29', 'description' => 'vendo bici poco uso con frenos de disco', 'type' => 'PRODUCT', 'category_id' => (int) service('categories')->category('productos')['id']];
    }

    // ---------------------------------------------------------------- Endpoint: mejorar publicación

    public function testImproveListingNeedsLoginAndCsrf(): void
    {
        $this->provider($this->goodAnswer());

        $this->assertSame(401, $this->ajax('/api/ia/mejorar-publicacion', $this->body(), null)->response()->getStatusCode());

        $this->session($this->user());
        $this->withHeaders(['Accept' => 'application/json']);
        $this->withBodyFormat('json');
        try {
            $status = $this->call('post', '/api/ia/mejorar-publicacion', $this->body())->response()->getStatusCode();
        } catch (\CodeIgniter\Security\Exceptions\SecurityException) {
            $status = 403;
        }
        $this->assertSame(403, $status, 'Sin token CSRF.');
    }

    public function testImproveListingReturnsTheSuggestion(): void
    {
        $this->provider($this->goodAnswer());

        $response = $this->ajax('/api/ia/mejorar-publicacion', $this->body(), $this->user());
        $data     = $this->json($response);

        $this->assertSame(200, $response->response()->getStatusCode(), json_encode($data));
        $this->assertTrue($data['ok']);
        $this->assertSame('Bicicleta de montaña aro 29 en excelente estado', $data['suggestion']['title']);
        $this->assertSame(29, $data['remaining']);
    }

    public function testErrorsMapToMeaningfulStatusCodes(): void
    {
        $this->provider($this->goodAnswer());
        $this->assertSame(403, $this->ajax('/api/ia/mejorar-publicacion', $this->body(), $this->user('free'))->response()->getStatusCode(), 'Plan sin IA');
        $this->assertSame(422, $this->ajax('/api/ia/mejorar-publicacion', ['title' => 'hola'], $this->user())->response()->getStatusCode(), 'Poco texto');

        $this->provider(new AiException('boom'));
        $down = $this->ajax('/api/ia/mejorar-publicacion', $this->body(), $this->user());
        $this->assertSame(503, $down->response()->getStatusCode());
        $this->assertStringNotContainsString('boom', json_encode($this->json($down)));

        $this->provider('Esto no es JSON');
        $this->assertSame(502, $this->ajax('/api/ia/mejorar-publicacion', $this->body(), $this->user())->response()->getStatusCode(), 'Respuesta ilegible');

        $this->provider($this->goodAnswer());
        service('settings')->set('ai.daily_limit', 1);
        $user = $this->user();
        $this->assertSame(200, $this->ajax('/api/ia/mejorar-publicacion', $this->body(), $user)->response()->getStatusCode());
        $limited = $this->ajax('/api/ia/mejorar-publicacion', $this->body(), $user);
        $this->assertSame(429, $limited->response()->getStatusCode());
        $this->assertSame('limit', $this->json($limited)['reason']);
    }

    // ---------------------------------------------------------------- Endpoint: cotización

    private function openRequest(User $owner): \App\Entities\Listing
    {
        $services = service('categories')->category('servicios');
        $request  = $this->makeListing($owner, ['title' => 'Busco electricista para instalar tablero', 'price' => null, 'price_mode' => 'on_request', 'category_id' => (int) $services['id'], 'subcategory_id' => (int) $services['subs'][0]['id']], ListingType::REQUEST);
        model(\App\Models\RequestModel::class)->insert(['listing_id' => $request->id, 'target_kind' => 'service', 'budget_min' => 100000, 'budget_max' => 300000, 'budget_currency' => 'CLP', 'urgency' => 'normal', 'request_state' => 'open'], false);

        return $request;
    }

    public function testDraftQuoteEndpoint(): void
    {
        $this->provider('Hola, puedo instalar el tablero eléctrico con materiales certificados. Conversemos por el chat para coordinar una visita y definir los detalles.');
        $request = $this->openRequest($this->makeUser());
        $pro     = $this->user();

        $ok = $this->ajax('/api/ia/redactar-cotizacion', ['request_id' => $request->id], $pro);
        $this->assertSame(200, $ok->response()->getStatusCode(), json_encode($this->json($ok)));
        $this->assertStringContainsString('tablero', $this->json($ok)['text']);

        $this->assertSame(404, $this->ajax('/api/ia/redactar-cotizacion', ['request_id' => 999999], $pro)->response()->getStatusCode());
        $this->assertSame(403, $this->ajax('/api/ia/redactar-cotizacion', ['request_id' => $request->id], $this->user('free'))->response()->getStatusCode());

        $own = $this->openRequest($pro);
        $this->assertSame(403, $this->ajax('/api/ia/redactar-cotizacion', ['request_id' => $own->id], $pro)->response()->getStatusCode(), 'No se cotiza la propia solicitud.');
    }

    // ---------------------------------------------------------------- Botones en las páginas

    private function draft(User $user): int
    {
        return service('listings')->createDraft($user, ListingType::PRODUCT)->id;
    }

    public function testTheWizardOffersTheAssistantToEligiblePlansAndAnUpsellToOthers(): void
    {
        $this->provider($this->goodAnswer());

        $pro  = $this->user();
        $html = $this->page('/publicar/' . $this->draft($pro) . '/paso/info', $pro);
        $this->assertStringContainsString('Asistente con IA', $html);
        $this->assertStringContainsString('Mejorar mi texto', $html);
        $this->assertStringContainsString('api/ia/mejorar-publicacion', $html);

        $free = $this->user('free');
        $htmlFree = $this->page('/publicar/' . $this->draft($free) . '/paso/info', $free);
        $this->assertStringNotContainsString('Mejorar mi texto', $htmlFree);
        $this->assertStringContainsString('disponible en planes PRO', $htmlFree);
    }

    public function testTheAssistantIsHiddenWhenItIsNotConfiguredOrTurnedOff(): void
    {
        $pro   = $this->user();
        $draft = $this->draft($pro);

        $this->provider($this->goodAnswer(), false);
        $this->assertStringNotContainsString('Asistente con IA', $this->page("/publicar/{$draft}/paso/info", $pro), 'Sin clave: no se muestra nada.');

        $this->provider($this->goodAnswer());
        service('settings')->set('ai.enabled', false);
        $this->assertStringNotContainsString('Asistente con IA', $this->page("/publicar/{$draft}/paso/info", $pro), 'Apagado desde el panel.');
    }

    public function testStepsWithoutTitleOrDescriptionDoNotShowTheAssistant(): void
    {
        $this->provider($this->goodAnswer());
        $pro   = $this->user();
        $draft = $this->draft($pro);

        $this->assertStringNotContainsString('Mejorar mi texto', $this->page("/publicar/{$draft}/paso/category", $pro));
    }

    public function testTheQuoteFormOffersTheDraftButton(): void
    {
        $this->provider('Texto');
        $pro = $this->makeUser([], 'PROFESSIONAL');   // cotizar es de profesionales
        service('plans')->activate($pro->id, service('plans')->find('pro'), 'monthly', 'test', null, 0);
        $request = $this->openRequest($this->makeUser());
        db_connect()->table('professional_profiles')->insert(['user_id' => $pro->id, 'slug' => 'pro-prueba-' . $pro->id, 'created_at' => now_db(), 'updated_at' => now_db()]);

        $html = $this->page('/solicitudes/' . $request->id . '/cotizar', $pro);

        $this->assertStringContainsString('Redactar borrador', $html);
        $this->assertStringContainsString('api/ia/redactar-cotizacion', $html);
    }

    public function testPricingCardsNoLongerSayComingSoonForAiAndApi(): void
    {
        $this->session(null);
        $html = (string) $this->get('/planes')->response()->getBody();

        $this->assertStringContainsString('Asistente con IA', $html);
        $this->assertStringNotContainsString('Próximamente', $html);
    }
}
