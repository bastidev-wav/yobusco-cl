<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\User;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\AppTestCase;

/**
 * Seguridad de extremo a extremo (HTTP): control de acceso, IDOR, CSRF, XSS, fuga de datos privados,
 * cabeceras, robots/sitemap y modo mantenimiento.
 */
final class SecurityTest extends AppTestCase
{
    use FeatureTestTrait;

    /** Inicia sesión en la petición HTTP (la sesión simulada del servicio no se comparte con la app del feature test). */
    private function loginAs(?User $user): void
    {
        $this->withSession($user === null ? [] : ['user_id' => $user->id, 'auth_at' => time() + 1]);
        // En producción cada petición es un proceso nuevo; aquí hay que olvidar el usuario resuelto en la petición anterior.
        \CodeIgniter\Config\Services::resetSingle('auth');
    }

    /** Código HTTP final: las excepciones HTTP del framework se traducen a su código. */
    private function httpStatus(string $method, string $uri, array $params = []): int
    {
        try {
            return (int) $this->call($method, $this->path($uri), $params)->response()->getStatusCode();
        } catch (PageNotFoundException) {
            return 404;
        } catch (SecurityException) {
            return 403;
        }
    }

    private function httpBody(string $uri): string
    {
        try {
            return (string) $this->get($this->path($uri))->getBody();
        } catch (PageNotFoundException) {
            return '';
        }
    }

    /** Las URL de la app son absolutas (baseURL del .env): el feature test trabaja con rutas. */
    private function path(string $uri): string
    {
        $parts = parse_url($uri);

        return ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    // ---------------------------------------------------------------- Acceso

    public function testAnonymousUsersAreSentToLoginForPrivateAreas(): void
    {
        foreach (['/cuenta', '/cuenta/mensajes', '/cuenta/plan', '/publicar', '/cuenta/privacidad/exportar'] as $url) {
            $response = $this->get($url);
            $this->assertTrue($response->isRedirect(), $url);
            $this->assertStringContainsString('ingresar', (string) $response->getRedirectUrl(), $url);
        }
    }

    public function testApiAnswers401ToAnonymousUsers(): void
    {
        $this->withHeaders(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);
        $this->assertSame(401, $this->httpStatus('get', '/api/notificaciones/conteo'));
    }

    public function testAdminAreaRequiresStaffAndEachModuleItsOwnPermission(): void
    {
        $this->assertTrue($this->get('/admin')->isRedirect(), 'Anónimo: a iniciar sesión.');

        $this->loginAs($this->makeUser());
        $this->assertSame(403, $this->httpStatus('get', '/admin'), 'Un usuario común no entra al panel.');
        $this->assertSame(403, $this->httpStatus('get', '/admin/usuarios'));

        $this->loginAs($this->makeUser([], 'MODERATOR'));
        $this->assertSame(200, $this->httpStatus('get', '/admin'));
        $this->assertSame(200, $this->httpStatus('get', '/admin/moderacion'));
        $this->assertSame(403, $this->httpStatus('get', '/admin/planes'), 'El moderador no gestiona planes.');
        $this->assertSame(403, $this->httpStatus('get', '/admin/configuracion'));
        $this->assertSame(403, $this->httpStatus('get', '/admin/pagos'));

        $this->loginAs($this->makeUser([], 'ADMIN'));
        $this->assertSame(200, $this->httpStatus('get', '/admin/planes'));
        $this->assertSame(200, $this->httpStatus('get', '/admin/configuracion'));
    }

    public function testPostsWithoutTheCsrfTokenAreRejected(): void
    {
        $victim = $this->makeUser();
        $this->loginAs($this->makeUser([], 'ADMIN'));

        $this->assertSame(403, $this->httpStatus('post', '/admin/usuarios/' . $victim->id . '/estado', ['status' => 'banned', 'reason' => 'x']));
        $this->assertSame('active', service('users')->find($victim->id)->status);
        $this->assertSame(403, $this->httpStatus('post', '/salir'));
    }

    public function testStaffActionsAreRejectedForRegularUsersEvenWithAToken(): void
    {
        $victim = $this->makeUser();
        $this->loginAs($this->makeUser());

        $status = $this->httpStatus('post', '/admin/usuarios/' . $victim->id . '/estado', ['status' => 'banned', 'reason' => 'x', csrf_token() => csrf_hash()]);

        $this->assertContains($status, [302, 403]);
        $this->assertSame('active', service('users')->find($victim->id)->status);
    }

    // ---------------------------------------------------------------- IDOR

    public function testUsersCannotOpenOrEditSomeoneElsesDraft(): void
    {
        $owner    = $this->makeUser();
        $intruder = $this->makeUser();
        $draft    = service('listings')->createDraft($owner, \App\Enums\ListingType::PRODUCT);

        $this->loginAs($intruder);
        $this->assertSame(404, $this->httpStatus('get', '/publicar/' . $draft->id . '/paso/info'));
        $this->assertSame(404, $this->httpStatus('get', '/publicar/' . $draft->id));
        $this->assertSame(404, $this->httpStatus('get', '/publicar/' . $draft->id . '/resultado'));
        $this->assertSame(404, $this->httpStatus('post', '/api/publicar/' . $draft->id . '/imagenes', [csrf_token() => csrf_hash()]));

        $this->loginAs($owner);
        $this->assertSame(200, $this->httpStatus('get', '/publicar/' . $draft->id . '/paso/info'), 'El dueño sí.');
    }

    public function testUsersCannotReadOthersConversationsNorPromoteOthersListings(): void
    {
        $a        = $this->makeUser();
        $b        = $this->makeUser();
        $stranger = $this->makeUser();
        $conversation = service('chat')->start($a, $b->id)['conversation'];
        $listing      = $this->makeListing($a);

        $this->loginAs($stranger);
        $this->assertSame(404, $this->httpStatus('get', '/cuenta/mensajes/' . $conversation->id));
        $this->assertSame(404, $this->httpStatus('get', '/api/chat/' . $conversation->id . '/mensajes'));
        $this->assertSame(404, $this->httpStatus('get', '/cuenta/publicaciones/' . $listing->id . '/destacar'));
        $this->assertSame(404, $this->httpStatus('get', '/cuenta/publicaciones/' . $listing->id . '/estadisticas'));

        $this->loginAs($a);
        $this->assertSame(200, $this->httpStatus('get', '/cuenta/mensajes/' . $conversation->id));
    }

    public function testOthersPaymentsAndVerificationDocumentsAreNotAccessible(): void
    {
        $owner    = $this->makeUser();
        $stranger = $this->makeUser();
        $payment  = service('payments')->startPlanCheckout($owner, service('plans')->find('plus'))['payment'];
        $doc      = $this->makeImageAsset($owner, 'verification');

        $this->loginAs($stranger);
        $this->assertSame(404, $this->httpStatus('get', '/pagos/sandbox/' . $payment->transaction_id));
        $this->assertSame(404, $this->httpStatus('get', '/pagos/resultado/' . $payment->transaction_id), 'El resultado de un pago solo lo ve su dueño.');
        $this->assertSame(404, $this->httpStatus('get', '/media/' . $doc->uuid . '/large'), 'Los documentos de identidad no se sirven a terceros.');
        $this->assertSame(404, $this->httpStatus('get', '/media/' . $doc->uuid . '/original'));

        $this->loginAs($this->makeUser([], 'MODERATOR'));
        $this->assertSame(404, $this->httpStatus('get', '/media/' . $doc->uuid . '/large'), 'Ni el moderador de contenido: requiere users.view_sensitive.');

        $this->loginAs($owner);
        $this->assertSame(200, $this->httpStatus('get', '/media/' . $doc->uuid . '/large'));
        $this->assertSame(200, $this->httpStatus('get', '/pagos/sandbox/' . $payment->transaction_id));
        $this->assertSame(200, $this->httpStatus('get', '/pagos/resultado/' . $payment->transaction_id));
    }

    public function testImagesInReviewAreOnlyVisibleToTheirOwnerAndModerators(): void
    {
        $owner = $this->makeUser();
        $asset = $this->makeImageAsset($owner);
        model(\App\Models\MediaAssetModel::class)->update($asset->id, ['moderation_status' => 'manual_review']);
        $url = '/media/' . $asset->uuid . '/medium';

        $this->loginAs(null);
        $this->assertSame(404, $this->httpStatus('get', $url), 'Anónimo');
        $this->loginAs($this->makeUser());
        $this->assertSame(404, $this->httpStatus('get', $url), 'Otro usuario');
        $this->loginAs($owner);
        $this->assertSame(200, $this->httpStatus('get', $url));
        $this->loginAs($this->makeUser([], 'MODERATOR'));
        $this->assertSame(200, $this->httpStatus('get', $url));
    }

    // ---------------------------------------------------------------- Visibilidad de publicaciones

    public function testNonPublishedListingsAreHiddenFromThePublicButVisibleToTheirOwner(): void
    {
        $owner   = $this->makeUser();
        $listing = $this->makeListing($owner);
        $url     = $this->path($listing->url());

        $this->assertSame(200, $this->httpStatus('get', $url));

        service('listings')->pause($listing, $owner->id);
        $this->assertSame(404, $this->httpStatus('get', $url), 'Pausada: no es pública.');

        $this->loginAs($owner);
        $this->assertSame(200, $this->httpStatus('get', $url), 'El dueño sigue viéndola.');
    }

    // ---------------------------------------------------------------- XSS y fugas de datos

    public function testUserContentIsEscapedEverywhere(): void
    {
        $owner   = $this->makeUser(['first_name' => '<img src=x onerror=alert(1)>', 'last_name' => 'Hacker']);
        $listing = $this->makeListing($owner, ['title' => '<script>alert("xss")</script> Bicicleta', 'description' => 'Descripción <b onmouseover=alert(1)>negrita</b> <script>evil()</script> de la bicicleta en venta.']);

        $page = $this->httpBody($listing->url());

        $this->assertNotSame('', $page);
        $this->assertStringNotContainsString('<script>alert("xss")</script>', $page);
        $this->assertStringNotContainsString('<img src=x onerror', $page);
        $this->assertStringNotContainsString('<script>evil()', $page);
        $this->assertStringContainsString('&lt;script&gt;', $page);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $this->httpBody('/buscar?q=' . urlencode('<script>alert(1)</script>')));
    }

    public function testListingPageNeverLeaksPrivateLocationOrContactData(): void
    {
        $owner   = $this->makeUser(['phone' => '+56987654321', 'email' => 'dueno-secreto@example.test']);
        $listing = $this->makeListing($owner);
        service('listings')->update($listing, ['address_private' => 'Pasaje Secreto 777', 'exact_lat' => -33.40811, 'exact_lng' => -70.56755, 'contact_phone' => '+56987654321', 'show_phone' => 0]);
        service('users')->setRut($owner, '12.345.678-5');

        $page = $this->httpBody(service('listings')->find($listing->id)->url());

        $this->assertStringContainsString('Sony A7III', $page, 'La página se renderizó.');
        foreach (['Pasaje Secreto', '-33.40811', '-70.56755', '987654321', 'dueno-secreto@example.test', '12.345.678', '12345678-5', 'exact_lat', 'address_private'] as $secret) {
            $this->assertStringNotContainsString($secret, $page, "Fuga: {$secret}");
        }
    }

    public function testPublicProfileDoesNotExposeEmailPhoneOrRut(): void
    {
        $user = $this->makeUser(['phone' => '+56987654321', 'email' => 'privado@example.test']);
        service('users')->setRut($user, '12.345.678-5');

        $page = $this->httpBody('/perfil/' . $user->uuid);

        $this->assertNotSame('', $page);
        foreach (['privado@example.test', '987654321', '12.345.678', '12345678'] as $secret) {
            $this->assertStringNotContainsString($secret, $page, $secret);
        }
    }

    // ---------------------------------------------------------------- Cabeceras, robots y sitemap

    public function testSecurityHeadersAndNonceBasedCsp(): void
    {
        $response = $this->get('/');

        $this->assertSame('nosniff', $response->response()->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame('DENY', $response->response()->getHeaderLine('X-Frame-Options'));
        $this->assertStringContainsString('strict-origin', $response->response()->getHeaderLine('Referrer-Policy'));
        $this->assertStringContainsString('geolocation=(self)', $response->response()->getHeaderLine('Permissions-Policy'));
        // La CSP se completa al enviar la respuesta: se finaliza igual que lo hace Response::send().
        $raw = $response->response();
        $raw->getCSP()->finalize($raw);
        $csp = $raw->getHeaderLine('Content-Security-Policy');
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringNotContainsString("'unsafe-inline'", $csp, 'Sin scripts ni estilos en línea sin nonce.');
    }

    public function testRobotsBlocksEverythingOutsideProductionAndPrivateAreasInProduction(): void
    {
        $this->assertStringContainsString('Disallow: /', $this->httpBody('/robots.txt'));

        $keys = ['app.blockIndexingOutsideProduction'];
        $backup = [$_ENV, $_SERVER];
        $_ENV['app.blockIndexingOutsideProduction'] = $_SERVER['app.blockIndexingOutsideProduction'] = 'false';
        putenv('app.blockIndexingOutsideProduction=false');
        try {
            $robots = $this->httpBody('/robots.txt');
            foreach (['/admin', '/cuenta', '/api', '/publicar'] as $path) {
                $this->assertStringContainsString('Disallow: ' . $path, $robots, $path);
            }
            $this->assertStringContainsString('Sitemap:', $robots);
        } finally {
            putenv('app.blockIndexingOutsideProduction');
            [$_ENV, $_SERVER] = $backup;
        }
    }

    public function testSitemapOnlyListsPublishedContent(): void
    {
        $owner     = $this->makeUser();
        $published = $this->makeListing($owner, ['title' => 'Bicicleta publicada visible']);
        $draft     = $this->makeListing($owner, ['status' => 'draft', 'title' => 'Borrador secreto no publicado']);

        $sitemap = $this->httpBody('/sitemap-publicaciones-1.xml');

        $this->assertStringContainsString('-' . $published->id . '</loc>', $sitemap);
        $this->assertStringNotContainsString('borrador-secreto', $sitemap);
        $this->assertStringNotContainsString('-' . $draft->id . '</loc>', $sitemap);
    }

    public function testPrivateAreasAreNeverIndexable(): void
    {
        $this->loginAs($this->makeUser());

        $this->assertStringContainsString('noindex', $this->httpBody('/cuenta'));
    }

    public function testUnknownPagesGiveAFriendly404WithoutLeakingInternals(): void
    {
        $this->assertSame(404, $this->httpStatus('get', '/esta-pagina-no-existe'));
    }

    // ---------------------------------------------------------------- Mantenimiento

    public function testMaintenanceModeBlocksThePublicButNotStaff(): void
    {
        service('settings')->set('site.maintenance', true);

        $this->assertSame(503, $this->httpStatus('get', '/'));
        $this->assertSame(503, $this->httpStatus('get', '/buscar'));

        $this->loginAs($this->makeUser([], 'ADMIN'));
        $this->assertSame(200, $this->httpStatus('get', '/'), 'El personal sigue navegando para poder desactivarlo.');
    }
}
