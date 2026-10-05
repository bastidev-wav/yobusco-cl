<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\User;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Tests\Support\AppTestCase;

/**
 * API pública v1 por HTTP: autenticación con token, ámbitos, límite de tasa, aislamiento entre cuentas, creación y
 * ciclo de vida de publicaciones con las mismas reglas del sitio, y catálogos.
 */
final class ApiHttpTest extends AppTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        cache()->clean();   // el límite de tasa usa la caché: no debe arrastrar contadores de otras corridas
    }

    protected function tearDown(): void
    {
        Services::reset();
        parent::tearDown();
    }

    // ---------------------------------------------------------------- Ayudas

    /** @return array{0: User, 1: string} usuario con plan con API y su token */
    private function apiUser(string $scope = 'write'): array
    {
        $user = $this->makeUser();
        service('plans')->activate($user->id, service('plans')->find('business_plus'), 'monthly', 'test', null, 0);

        return [$user, service('apiTokens')->create($user, 'Pruebas', $scope)['token']];
    }

    private function request(string $method, string $uri, ?string $token, array $payload = [], bool $json = true): TestResponse
    {
        Services::resetSingle('apiTokens');
        $headers = $token !== null ? ['Authorization' => 'Bearer ' . $token] : [];
        $this->withHeaders($headers);
        if ($json) {
            $this->withBodyFormat('json');
        }

        return $this->call($method, $uri, $payload);
    }

    /** @return array<string, mixed> */
    private function body(TestResponse $response): array
    {
        return json_decode((string) $response->response()->getBody(), true) ?? [];
    }

    private function productPayload(array $override = []): array
    {
        $category = service('categories')->category('productos');

        return $override + [
            'type' => 'PRODUCT', 'title' => 'Bicicleta de montaña aro 29 casi nueva', 'description' => 'Bicicleta con 21 velocidades y frenos de disco, poco uso. Incluye casco y bomba de aire para entregar lista para usar.',
            'category_id' => (int) $category['id'], 'subcategory_id' => (int) $category['subs'][0]['id'], 'commune_id' => $this->communeId('Ñuñoa'),
            'price' => 250000, 'currency' => 'CLP', 'price_mode' => 'fixed', 'item_condition' => 'used', 'tags' => ['bicicleta', 'deporte'],
        ];
    }

    private function createProduct(string $token, array $override = []): int
    {
        $response = $this->request('post', '/api/v1/listings', $token, $this->productPayload($override));
        $this->assertSame(201, $response->response()->getStatusCode(), json_encode($this->body($response)));

        return (int) $this->body($response)['data']['id'];
    }

    // ---------------------------------------------------------------- Autenticación

    public function testRequestsWithoutAValidTokenGetAJsonError(): void
    {
        $missing = $this->request('get', '/api/v1/me', null);
        $this->assertSame(401, $missing->response()->getStatusCode());
        $this->assertSame('missing_token', $this->body($missing)['error']['code']);
        $this->assertStringContainsString('Bearer', $missing->response()->getHeaderLine('WWW-Authenticate'));
        $this->assertStringContainsString('application/json', $missing->response()->getHeaderLine('Content-Type'));

        $bad = $this->request('get', '/api/v1/me', 'ybk_' . str_repeat('a', 48));
        $this->assertSame(401, $bad->response()->getStatusCode());
        $this->assertSame('invalid_token', $this->body($bad)['error']['code']);
    }

    public function testUnknownApiRoutesAnswerJsonNotTheHtml404(): void
    {
        $response = $this->request('get', '/api/v1/no-existe', null);

        $this->assertSame(404, $response->response()->getStatusCode());
        $this->assertSame('not_found', $this->body($response)['error']['code']);
    }

    public function testMeShowsThePlanAndLimitsAndSetsNoCookies(): void
    {
        [$user, $token] = $this->apiUser('read');

        $response = $this->request('get', '/api/v1/me', $token);
        $data     = $this->body($response)['data'];

        $this->assertSame(200, $response->response()->getStatusCode());
        $this->assertSame($user->id, $data['id']);
        $this->assertSame('business_plus', $data['plan']['code']);
        $this->assertNull($data['limits']['active_listings']['limit'], 'Ilimitadas = null');
        $this->assertSame('read', $data['token']['scope']);
        $this->assertSame('', $response->response()->getHeaderLine('Set-Cookie'), 'La API no inicia sesión ni crea cookies.');
        $this->assertStringContainsString('no-store', $response->response()->getHeaderLine('Cache-Control'));
        $this->assertNotEmpty($response->response()->getHeaderLine('X-RateLimit-Limit'));
    }

    public function testReadOnlyTokensCannotModifyAnything(): void
    {
        [, $token] = $this->apiUser('read');

        $post = $this->request('post', '/api/v1/listings', $token, $this->productPayload());

        $this->assertSame(403, $post->response()->getStatusCode());
        $this->assertSame('insufficient_scope', $this->body($post)['error']['code']);
        $this->assertSame(0, model(\App\Models\ListingModel::class)->countAllResults());
    }

    public function testApiRequestsDoNotNeedACsrfToken(): void
    {
        [, $token] = $this->apiUser();

        $this->assertSame(201, $this->request('post', '/api/v1/listings', $token, $this->productPayload())->response()->getStatusCode());
    }

    public function testTheRateLimitIsPerTokenAndAnswers429(): void
    {
        platform()->apiRateLimitPerMinute = 3;
        [, $token]  = $this->apiUser();
        [, $other]  = $this->apiUser();

        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(200, $this->request('get', '/api/v1/me', $token)->response()->getStatusCode());
        }
        $limited = $this->request('get', '/api/v1/me', $token);

        $this->assertSame(429, $limited->response()->getStatusCode());
        $this->assertSame('rate_limited', $this->body($limited)['error']['code']);
        $this->assertGreaterThanOrEqual(1, (int) $limited->response()->getHeaderLine('Retry-After'));
        $this->assertSame(200, $this->request('get', '/api/v1/me', $other)->response()->getStatusCode(), 'Otro token tiene su propio cupo.');
    }

    // ---------------------------------------------------------------- Crear y editar

    public function testCreatingAListingUsesTheSameRulesAsTheWebsite(): void
    {
        [$user, $token] = $this->apiUser();

        $response = $this->request('post', '/api/v1/listings', $token, $this->productPayload());
        $data     = $this->body($response)['data'];

        $this->assertSame(201, $response->response()->getStatusCode());
        $this->assertStringContainsString('/api/v1/listings/' . $data['id'], $response->response()->getHeaderLine('Location'));
        $this->assertSame(['PRODUCT', 'draft'], [$data['type'], $data['status']]);
        $this->assertSame('Bicicleta de montaña aro 29 casi nueva', $data['title']);
        $this->assertSame(250000.0, (float) $data['price']['amount']);
        $this->assertSame('Ñuñoa', $data['location']['commune']);
        $this->assertSame(['bicicleta', 'deporte'], $data['tags']);
        $this->assertSame($user->id, (int) db_connect()->table('listings')->where('id', $data['id'])->get()->getRow('user_id'));
        $this->assertSame('used', db_connect()->table('products')->where('listing_id', $data['id'])->get()->getRow('item_condition'));
    }

    public function testValidationErrorsAreReportedPerFieldButTheValidPartIsKeptAsADraft(): void
    {
        [, $token] = $this->apiUser();

        $response = $this->request('post', '/api/v1/listings', $token, $this->productPayload(['title' => 'Corto', 'price' => 'mucho', 'commune_id' => 99999]));
        $body     = $this->body($response);

        $this->assertSame(422, $response->response()->getStatusCode());
        $this->assertSame('validation_error', $body['error']['code']);
        $this->assertEqualsCanonicalizing(['title', 'price', 'commune_id'], array_keys($body['error']['fields']));
        $this->assertSame('draft', $body['data']['status'], 'El borrador existe para corregirlo con PATCH.');
    }

    public function testBadRequestsAreRejectedWithClearCodes(): void
    {
        [, $token] = $this->apiUser();

        $this->assertSame(400, $this->request('post', '/api/v1/listings', $token, [])->response()->getStatusCode(), 'Cuerpo vacío');
        $noType = $this->request('post', '/api/v1/listings', $token, ['title' => 'Sin tipo de publicación']);
        $this->assertSame(422, $noType->response()->getStatusCode());
        $this->assertArrayHasKey('type', $this->body($noType)['error']['fields']);
        $this->assertSame(422, $this->request('post', '/api/v1/listings', $token, ['type' => 'AUTO'])->response()->getStatusCode());
    }

    public function testBadlyEncodedTextGetsAJsonErrorInsteadOfAServerError(): void
    {
        [, $token] = $this->apiUser();
        Services::resetSingle('apiTokens');
        $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json']);

        // «montaña» en Latin-1 (un solo byte 0xF1): no es UTF-8 válido.
        $latin1 = $this->withBody("{\"type\":\"PRODUCT\",\"title\":\"Bicicleta de monta\xF1a aro 29\"}")->call('post', '/api/v1/listings');
        $this->assertSame(400, $latin1->response()->getStatusCode());
        $this->assertSame('invalid_encoding', $this->body($latin1)['error']['code']);

        $query = $this->request('get', '/api/v1/search?q=monta%F1a', $token);
        $this->assertSame(400, $query->response()->getStatusCode());
        $this->assertSame('invalid_encoding', $this->body($query)['error']['code']);

        $valid = $this->request('get', '/api/v1/search?q=monta%C3%B1a', $token);
        $this->assertSame(200, $valid->response()->getStatusCode(), 'La «ñ» bien codificada pasa sin problemas.');

        $created = $this->request('post', '/api/v1/listings', $token, $this->productPayload(['title' => 'Bicicleta de montaña aro 29 en buen estado']));
        $this->assertSame(201, $created->response()->getStatusCode());
    }

    public function testTheTypeStatusAndOwnerCannotBeSetThroughTheBody(): void
    {
        [$user, $token] = $this->apiUser();
        $other = $this->makeUser();
        $id    = $this->createProduct($token, ['status' => 'published', 'user_id' => $other->id, 'id' => 1, 'featured_until' => '2099-01-01', 'views_count' => 99999]);

        $row = db_connect()->table('listings')->where('id', $id)->get()->getRowArray();
        $this->assertSame('draft', $row['status']);
        $this->assertSame($user->id, (int) $row['user_id']);
        $this->assertNull($row['featured_until']);
        $this->assertSame(0, (int) $row['views_count']);

        $patched = $this->request('patch', '/api/v1/listings/' . $id, $token, ['type' => 'SERVICE', 'status' => 'published', 'title' => 'Bicicleta de montaña aro 29 editada']);
        $this->assertSame(200, $patched->response()->getStatusCode());
        $this->assertSame(['PRODUCT', 'draft'], [$this->body($patched)['data']['type'], $this->body($patched)['data']['status']]);
        $this->assertSame('Bicicleta de montaña aro 29 editada', $this->body($patched)['data']['title']);
    }

    public function testPropertyListingsAcceptTheirOwnFields(): void
    {
        [, $token] = $this->apiUser();
        $category  = service('categories')->category('propiedades');
        $sub       = service('categories')->subcategoryBySlug((int) $category['id'], 'departamentos');

        $response = $this->request('post', '/api/v1/listings', $token, [
            'type' => 'PROPERTY_RENT', 'title' => 'Departamento 2D 1B cerca del metro', 'description' => 'Departamento luminoso con balcón, cocina equipada y estacionamiento incluido, a pasos del metro.',
            'subcategory_id' => (int) $sub['id'], 'commune_id' => $this->communeId('Providencia'), 'price' => 520000, 'currency' => 'CLP', 'price_mode' => 'fixed',
            'bedrooms' => 2, 'bathrooms' => 1, 'built_area' => 55, 'parking_spots' => 1, 'common_expenses' => 85000,
        ]);
        $data = $this->body($response)['data'];

        $this->assertSame(201, $response->response()->getStatusCode(), json_encode($this->body($response)));
        $this->assertSame('PROPERTY_RENT', $data['type']);
        $property = db_connect()->table('properties')->where('listing_id', $data['id'])->get()->getRowArray();
        $this->assertSame(['rent', 2, 1, 1], [$property['operation'], (int) $property['bedrooms'], (int) $property['bathrooms'], (int) $property['parking_spots']]);
    }

    // ---------------------------------------------------------------- Aislamiento entre cuentas

    public function testListingsAreIsolatedBetweenAccounts(): void
    {
        [, $tokenA] = $this->apiUser();
        [, $tokenB] = $this->apiUser();
        $id = $this->createProduct($tokenA);

        $this->assertSame(404, $this->request('get', '/api/v1/listings/' . $id, $tokenB)->response()->getStatusCode());
        $this->assertSame(404, $this->request('patch', '/api/v1/listings/' . $id, $tokenB, ['title' => 'Secuestrada por otra cuenta'])->response()->getStatusCode());
        $this->assertSame(404, $this->request('delete', '/api/v1/listings/' . $id, $tokenB)->response()->getStatusCode());
        $this->assertSame(404, $this->request('post', '/api/v1/listings/' . $id . '/publish', $tokenB, ['accept_policies' => true])->response()->getStatusCode());
        $this->assertSame(404, $this->request('post', '/api/v1/listings/' . $id . '/pause', $tokenB)->response()->getStatusCode());
        $this->assertSame([], $this->body($this->request('get', '/api/v1/listings', $tokenB))['data'], 'El listado de B no incluye lo de A.');

        $this->assertSame('Bicicleta de montaña aro 29 casi nueva', db_connect()->table('listings')->where('id', $id)->get()->getRow('title'));
    }

    public function testListingsAreListedWithPaginationAndStatusFilter(): void
    {
        [, $token] = $this->apiUser();
        for ($i = 0; $i < 3; $i++) {
            $this->createProduct($token, ['title' => "Bicicleta de montaña número {$i} usada"]);
        }

        $page = $this->body($this->request('get', '/api/v1/listings?per_page=2&page=2', $token));
        $this->assertSame(['page' => 2, 'per_page' => 2, 'total' => 3, 'pages' => 2], $page['meta']);
        $this->assertCount(1, $page['data']);

        $this->assertCount(3, $this->body($this->request('get', '/api/v1/listings?status=draft', $token))['data']);
        $this->assertCount(0, $this->body($this->request('get', '/api/v1/listings?status=published', $token))['data']);
        $this->assertCount(3, $this->body($this->request('get', '/api/v1/listings?status=inventado', $token))['data'], 'Un estado desconocido se ignora.');
    }

    // ---------------------------------------------------------------- Ciclo de vida

    public function testPublishingNeedsExplicitConsentAndACompleteListing(): void
    {
        [$user, $token] = $this->apiUser();
        $id = $this->createProduct($token);

        $noConsent = $this->request('post', '/api/v1/listings/' . $id . '/publish', $token, []);
        $this->assertSame(422, $noConsent->response()->getStatusCode());
        $this->assertArrayHasKey('accept_policies', $this->body($noConsent)['error']['fields']);

        $noPhoto = $this->request('post', '/api/v1/listings/' . $id . '/publish', $token, ['accept_policies' => true]);
        $this->assertSame(422, $noPhoto->response()->getStatusCode());
        $this->assertSame('cannot_publish', $this->body($noPhoto)['error']['code']);
        $this->assertStringContainsString('foto', mb_strtolower(implode(' ', $this->body($noPhoto)['error']['details'])));

        service('images')->attachToListing(service('listings')->find($id), $this->makeImageAsset($user));
        $published = $this->request('post', '/api/v1/listings/' . $id . '/publish', $token, ['accept_policies' => true]);

        $this->assertSame(200, $published->response()->getStatusCode(), json_encode($this->body($published)));
        $this->assertSame('published', $this->body($published)['data']['status']);
        $this->assertNotNull($this->body($published)['data']['dates']['expires_at']);
    }

    public function testPauseResumeCloseAndRenewFollowTheSiteRules(): void
    {
        [$user, $token] = $this->apiUser();
        $id = $this->createProduct($token);
        service('images')->attachToListing(service('listings')->find($id), $this->makeImageAsset($user));
        $this->request('post', '/api/v1/listings/' . $id . '/publish', $token, ['accept_policies' => true]);

        $this->assertSame(409, $this->request('post', '/api/v1/listings/' . $id . '/resume', $token)->response()->getStatusCode(), 'No está pausada.');
        $this->assertSame('paused', $this->body($this->request('post', '/api/v1/listings/' . $id . '/pause', $token))['data']['status']);
        $this->assertSame(409, $this->request('post', '/api/v1/listings/' . $id . '/pause', $token)->response()->getStatusCode(), 'Ya está pausada.');
        $this->assertSame('published', $this->body($this->request('post', '/api/v1/listings/' . $id . '/resume', $token))['data']['status']);
        $this->assertSame('sold', $this->body($this->request('post', '/api/v1/listings/' . $id . '/close', $token))['data']['status']);
        $this->assertSame(409, $this->request('post', '/api/v1/listings/' . $id . '/renew', $token)->response()->getStatusCode(), 'Una vendida no se renueva.');
        $this->assertSame(404, $this->request('post', '/api/v1/listings/' . $id . '/volar', $token)->response()->getStatusCode());
    }

    public function testDeletingHidesTheListing(): void
    {
        [, $token] = $this->apiUser();
        $id = $this->createProduct($token);

        $this->assertSame(200, $this->request('delete', '/api/v1/listings/' . $id, $token)->response()->getStatusCode());
        $this->assertSame(404, $this->request('get', '/api/v1/listings/' . $id, $token)->response()->getStatusCode());
        $this->assertSame(404, $this->request('delete', '/api/v1/listings/' . $id, $token)->response()->getStatusCode());
    }

    public function testOwnerDetailIncludesPrivateDataThatNeverReachesTheGeneralListing(): void
    {
        [, $token] = $this->apiUser();
        $id = $this->createProduct($token, ['address_private' => 'Calle Secreta 123', 'exact_lat' => -33.4081, 'exact_lng' => -70.5675]);

        $own = $this->body($this->request('get', '/api/v1/listings/' . $id, $token))['data'];
        $this->assertSame('Calle Secreta 123', $own['private']['address'], 'Es SU dirección: el dueño la ve.');
        $this->assertNotEquals(-33.4081, $own['location']['lat'], 'Pero la coordenada pública sigue siendo la aproximada.');

        $summary = $this->body($this->request('get', '/api/v1/listings', $token))['data'][0];
        $this->assertArrayNotHasKey('private', $summary, 'El resumen del listado no lleva datos privados.');
    }

    public function testRemovingAnImageOfAnotherAccountsListingIsNotPossible(): void
    {
        [$owner, $tokenA] = $this->apiUser();
        [, $tokenB]       = $this->apiUser();
        $id    = $this->createProduct($tokenA);
        $asset = $this->makeImageAsset($owner);
        service('images')->attachToListing(service('listings')->find($id), $asset);

        $this->assertSame(404, $this->request('delete', "/api/v1/listings/{$id}/images/{$asset->id}", $tokenB)->response()->getStatusCode());
        $this->assertSame(200, $this->request('delete', "/api/v1/listings/{$id}/images/{$asset->id}", $tokenA)->response()->getStatusCode());
        $this->assertSame(404, $this->request('delete', "/api/v1/listings/{$id}/images/{$asset->id}", $tokenA)->response()->getStatusCode());
    }

    public function testDraftsAreCapped(): void
    {
        [$user, $token] = $this->apiUser();
        for ($i = 0; $i < \App\Services\ApiListingService::MAX_DRAFTS; $i++) {
            service('listings')->createDraft($user, \App\Enums\ListingType::PRODUCT);
        }

        $response = $this->request('post', '/api/v1/listings', $token, $this->productPayload());

        $this->assertSame(422, $response->response()->getStatusCode());
        $this->assertStringContainsString('borradores', json_encode($this->body($response)));
    }

    // ---------------------------------------------------------------- Catálogos

    public function testCatalogsExposeCategoriesAndCommunes(): void
    {
        [, $token] = $this->apiUser('read');

        $categories = $this->body($this->request('get', '/api/v1/categories', $token))['data'];
        $slugs      = array_column($categories, 'slug');
        $this->assertContains('productos', $slugs);
        $this->assertNotEmpty($categories[0]['subcategories'][0]['id']);

        $all    = $this->body($this->request('get', '/api/v1/communes', $token))['data'];
        $region = (int) service('geo')->communeBySlug('tucapel')['region_id'];
        $inRegion = $this->body($this->request('get', '/api/v1/communes?region_id=' . $region, $token))['data'];
        $this->assertCount(346, $all);
        $this->assertContains('Tucapel', array_column($inRegion, 'name'));
        $this->assertLessThan(346, count($inRegion));
    }

    public function testLeadsEndpointListsRequestsThatMatchMyOffers(): void
    {
        [, $token] = $this->apiUser('read');

        $response = $this->request('get', '/api/v1/leads', $token);

        $this->assertSame(200, $response->response()->getStatusCode());
        $this->assertIsArray($this->body($response)['data']);
    }
}
