<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\User;
use App\Enums\ListingType;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\AppTestCase;

/**
 * Flujos de extremo a extremo por HTTP **con** token CSRF válido (los casos sin token viven en SecurityTest):
 * ingreso, favoritos, estado de salud y publicar con la opción de destacar.
 */
final class FlowsTest extends AppTestCase
{
    use FeatureTestTrait;

    private const CSRF = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';

    /** Sesión de la petición HTTP: con o sin usuario, siempre con el token CSRF de la sesión. */
    private function session(?User $user = null): void
    {
        $this->withSession(($user === null ? [] : ['user_id' => $user->id, 'auth_at' => time() + 1]) + ['csrf_test_name' => self::CSRF]);
        Services::resetSingle('auth');
        Services::resetSingle('security');   // el token CSRF de la petición anterior no debe sobrevivir entre tests
    }

    /** POST con token CSRF (campo de formulario). */
    private function submit(string $uri, array $params = []): \CodeIgniter\Test\TestResponse
    {
        return $this->call('post', $uri, $params + ['csrf_test_name' => self::CSRF]);
    }

    /** Decodifica el cuerpo JSON de una respuesta de la API. */
    private function jsonOf(\CodeIgniter\Test\TestResponse $response): array
    {
        return json_decode((string) $response->getJSON(), true) ?? [];
    }

    // ---------------------------------------------------------------- Salud

    public function testHealthEndpointReportsOkWithoutExposingInternals(): void
    {
        $this->session();
        $response = $this->get('/api/health');

        $this->assertSame(200, $response->response()->getStatusCode());
        $this->assertSame(['status' => 'ok'], $this->jsonOf($response));
        $this->assertStringContainsString('no-store', $response->response()->getHeaderLine('Cache-Control'));
    }

    public function testHealthEndpointStaysAvailableInMaintenanceMode(): void
    {
        service('settings')->set('site.maintenance', true);
        $this->session();

        $this->assertSame(200, $this->get('/api/health')->response()->getStatusCode(), 'Un monitor debe poder consultar aunque el sitio esté en mantenimiento.');
    }

    /** Las URL de la app son absolutas (baseURL del .env): el feature test trabaja con rutas. */
    private function path(string $uri): string
    {
        return (string) parse_url($uri, PHP_URL_PATH);
    }

    // ---------------------------------------------------------------- SEO

    private function pageTitle(string $url): string
    {
        preg_match('#<title>(.*?)</title>#s', (string) $this->get($url)->getBody(), $m);

        return html_entity_decode(trim($m[1] ?? ''), ENT_QUOTES, 'UTF-8');
    }

    public function testListingTitleAddsTheCommuneUnlessTheTitleAlreadyMentionsIt(): void
    {
        $owner    = $this->makeUser();
        $communeId = $this->communeId('Providencia');
        $repeated = $this->makeListing($owner, ['title' => 'Busco gasfíter en Providencia para urgencia', 'commune_id' => $communeId]);
        $plain    = $this->makeListing($owner, ['title' => 'Bicicleta de montaña aro 29 impecable', 'commune_id' => $communeId]);
        $this->session();

        $this->assertSame('Busco gasfíter en Providencia para urgencia | YoBusco', $this->pageTitle($this->path($repeated->url())));
        $this->assertSame('Bicicleta de montaña aro 29 impecable en Providencia | YoBusco', $this->pageTitle($this->path($plain->url())));
    }

    // ---------------------------------------------------------------- Ingreso

    public function testLoginWithValidCredentialsStartsASessionAndGoesToTheAccount(): void
    {
        $user = $this->makeUser(['email' => 'flujo@example.test']);
        $this->session();

        $response = $this->submit('/ingresar', ['email' => 'flujo@example.test', 'password' => 'Clave-Segura-2026']);

        $this->assertTrue($response->isRedirect());
        $this->assertStringContainsString('/cuenta', (string) $response->getRedirectUrl());
        $this->assertSame($user->id, (int) session()->get('user_id'));
        $this->assertNotNull(service('users')->find($user->id)->last_login_at, 'Se registra el último ingreso.');
    }

    public function testLoginFailureShowsAGenericMessageAndNeverRevealsWhichPartWasWrong(): void
    {
        $this->makeUser(['email' => 'existe@example.test']);

        $this->session();
        $wrongPassword = $this->submit('/ingresar', ['email' => 'existe@example.test', 'password' => 'incorrecta-123']);
        $this->session();
        $unknownEmail = $this->submit('/ingresar', ['email' => 'no-existe@example.test', 'password' => 'incorrecta-123']);

        $this->assertTrue($wrongPassword->isRedirect());
        $this->assertTrue($unknownEmail->isRedirect());
        $this->assertSame(session()->getFlashdata('error'), 'El correo o la contraseña no son correctos.');
        $this->assertNull(session()->get('user_id'));
    }

    public function testRepeatedFailuresLockTheAccountEvenWithTheRightPasswordAfterwards(): void
    {
        $this->makeUser(['email' => 'bloqueo@example.test']);

        for ($i = 0; $i < platform()->maxLoginAttempts; $i++) {
            $this->session();
            $this->submit('/ingresar', ['email' => 'bloqueo@example.test', 'password' => 'mala-' . $i]);
        }

        $this->session();
        $this->submit('/ingresar', ['email' => 'bloqueo@example.test', 'password' => 'Clave-Segura-2026']);

        $this->assertNull(session()->get('user_id'), 'Tras demasiados intentos fallidos no entra ni con la contraseña correcta.');
        $this->assertStringContainsString('Demasiados intentos', (string) session()->getFlashdata('error'));
    }

    // ---------------------------------------------------------------- Favoritos

    public function testFavoriteTogglesOnAndOffThroughTheApi(): void
    {
        $owner   = $this->makeUser();
        $fan     = $this->makeUser();
        $listing = $this->makeListing($owner);

        $this->session($fan);
        $on = $this->jsonOf($this->submit('/api/favoritos/' . $listing->id));
        $this->assertTrue($on['ok']);
        $this->assertSame(1, db_connect()->table('favorites')->where(['user_id' => $fan->id, 'listing_id' => $listing->id])->countAllResults());

        $this->session($fan);
        $this->submit('/api/favoritos/' . $listing->id);
        $this->assertSame(0, db_connect()->table('favorites')->where(['user_id' => $fan->id, 'listing_id' => $listing->id])->countAllResults());
    }

    public function testFavoriteRequiresLoginAndAVisibleListing(): void
    {
        $listing = $this->makeListing($this->makeUser());
        $paused  = $this->makeListing($this->makeUser(), ['status' => 'paused']);

        // El JS de la app llama con estas cabeceras: sin sesión recibe 401 (no una redirección a una página HTML).
        $this->withHeaders(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);
        $this->session();
        $this->assertSame(401, $this->submit('/api/favoritos/' . $listing->id)->response()->getStatusCode());

        $this->session($this->makeUser());
        $this->assertSame(404, $this->submit('/api/favoritos/' . $paused->id)->response()->getStatusCode(), 'No se puede guardar una publicación que no es pública.');
    }

    // ---------------------------------------------------------------- Publicar con "destacar"

    /** Borrador de producto completo y con foto, listo para publicar. */
    private function readyDraft(User $owner): \App\Entities\Listing
    {
        $category = service('categories')->category('productos');
        $draft    = service('listings')->createDraft($owner, ListingType::PRODUCT);
        service('listings')->update($draft, [
            'title' => 'Bicicleta de montaña aro 29 casi nueva', 'description' => 'Bicicleta con 21 velocidades y frenos de disco, poco uso. Incluye casco y bomba de aire para entregar lista para usar.',
            'category_id' => (int) $category['id'], 'subcategory_id' => (int) $category['subs'][0]['id'], 'commune_id' => $this->communeId('Ñuñoa'),
            'price' => 250000, 'currency' => 'CLP', 'price_mode' => 'fixed',
        ]);
        $listing = service('listings')->find($draft->id);
        service('images')->attachToListing($listing, $this->makeImageAsset($owner));

        return $listing;
    }

    private function publishWith(User $owner, array $params): \App\Entities\Listing
    {
        $draft = $this->readyDraft($owner);
        $this->session($owner);
        $response = $this->submit('/publicar/' . $draft->id . '/publicar', $params);
        $this->assertTrue($response->isRedirect());
        $this->assertStringContainsString('/resultado', (string) $response->getRedirectUrl());

        return service('listings')->find($draft->id);
    }

    public function testPublishingWithTheFeaturedOptionHighlightsTheListingAndSpendsCredits(): void
    {
        $owner = $this->makeUser();
        service('credits')->grant($owner->id, 500, 'bonus', 'Saldo de prueba');
        $cost = service('promotions')->quote($owner->id, 'featured', 7)['cost'];

        $listing = $this->publishWith($owner, ['promo_kind' => 'featured', 'promo_days' => 7]);

        $this->assertSame('published', $listing->status);
        $this->assertTrue($listing->isFeatured(), 'Quedó destacada desde el primer día.');
        $this->assertSame(500 - $cost, service('credits')->balance($owner->id));
        $this->assertStringContainsString('destacada', implode(' ', (array) session()->getFlashdata('publish_notes')));
    }

    public function testPublishingWithoutCreditsStillPublishesAndExplainsWhyItWasNotFeatured(): void
    {
        $owner = $this->makeUser();   // sin créditos

        $listing = $this->publishWith($owner, ['promo_kind' => 'featured', 'promo_days' => 7]);

        $this->assertSame('published', $listing->status, 'Faltar créditos nunca impide publicar.');
        $this->assertFalse($listing->isFeatured());
        $this->assertSame(0, service('credits')->balance($owner->id));
        $this->assertStringContainsString('no pudimos destacarlo', implode(' ', (array) session()->getFlashdata('publish_notes')));
    }

    public function testPublishingWithoutThePromoOptionDoesNotChargeAnything(): void
    {
        $owner = $this->makeUser();
        service('credits')->grant($owner->id, 100, 'bonus', 'Saldo de prueba');

        foreach ([[], ['promo_kind' => 'none']] as $i => $params) {
            $listing = $this->publishWith($owner, $params);

            $this->assertSame('published', $listing->status, "caso {$i}");
            $this->assertFalse($listing->isFeatured(), "caso {$i}");
        }
        $this->assertSame(100, service('credits')->balance($owner->id));
    }

    public function testPublishFormOffersTheFeaturedOptionToEveryPlan(): void
    {
        foreach (['free', 'plus', 'pro'] as $plan) {
            $owner = $this->makeUser();
            if ($plan !== 'free') {
                service('plans')->activate($owner->id, service('plans')->find($plan), 'monthly', 'test', null, 0);
            }
            $draft = $this->readyDraft($owner);
            $this->session($owner);

            try {
                $html = (string) $this->get('/publicar/' . $draft->id . '/paso/publish')->getBody();
            } catch (PageNotFoundException) {
                $html = '';
            }

            $this->assertStringContainsString('promo_kind', $html, "El plan {$plan} debe ver la opción de destacar al publicar.");
        }
    }
}
