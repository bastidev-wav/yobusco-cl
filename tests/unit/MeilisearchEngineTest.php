<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ListingType;
use App\Services\Search\MeilisearchSearchEngine;
use App\Services\Search\SearchCriteria;
use App\Services\Search\SearchEngineFactory;
use CodeIgniter\Config\Services;
use Tests\Support\AppTestCase;
use Tests\Support\FakeHttpClient;

/**
 * Motor Meilisearch: consultas, filtros, orden, indexado, reindexado, respaldo en MySQL y privacidad de lo indexado.
 * Se prueba contra un doble del API REST (no hay un servidor Meilisearch real en la suite).
 *
 * Sin transacciones: el respaldo en MySQL usa FULLTEXT de InnoDB, que solo indexa lo confirmado.
 */
final class MeilisearchEngineTest extends AppTestCase
{
    protected bool $useTransactions = false;

    private FakeHttpClient $http;

    protected function setUp(): void
    {
        parent::setUp();

        $this->http = new FakeHttpClient();
        Services::injectMock('curlrequest', $this->http);
    }

    protected function tearDown(): void
    {
        Services::reset();
        parent::tearDown();
    }

    private function engine(): MeilisearchSearchEngine
    {
        return new MeilisearchSearchEngine('http://meili.test:7700', 'clave-maestra', 'test_index', 5);
    }

    /** @param list<int> $ids */
    private function hits(array $ids, ?int $total = null): array
    {
        return ['hits' => array_map(static fn (int $id): array => ['id' => $id], $ids), 'totalHits' => $total ?? count($ids), 'page' => 1];
    }

    private function criteria(array $params = []): SearchCriteria
    {
        return SearchCriteria::fromArray($params);
    }

    // ---------------------------------------------------------------- Ajustes y consultas

    public function testEveryFilteredAndSortedAttributeIsDeclaredInTheIndexSettings(): void
    {
        $engine = $this->engine();
        $c      = $this->criteria([
            'q' => 'casa', 'type' => ['PROPERTY_SALE', 'PRODUCT'], 'categoria' => 3, 'subcategoria' => 9, 'region' => 5, 'comuna' => 120, 'precio_min' => 1000, 'precio_max' => 9000000,
            'operacion' => 'rent', 'dormitorios' => 2, 'banos' => 1, 'estacionamientos' => 1, 'superficie_min' => 40, 'superficie_max' => 200, 'estado' => 'used', 'urgencia' => 'urgent',
            'destacados' => 1, 'con_fotos' => 1, 'lat' => -33.4, 'lng' => -70.6, 'radio' => 10,
        ]);
        $c->userId    = 7;
        $c->excludeId = 99;

        $settings   = $engine->settings();
        $filterable = $settings['filterableAttributes'];
        $filters    = $engine->filters($c, 1700000000);

        preg_match_all('/(?<![\w])(?:(_geoRadius)\(|([a-z_]+)\s*(?:!=|>=|<=|=|>|<|IN\b))/', implode(' ', $filters), $m);
        $used = array_unique(array_filter([...$m[1], ...$m[2]]));
        $used = array_map(static fn (string $a): string => $a === '_geoRadius' ? '_geo' : $a, $used);

        $this->assertGreaterThan(15, count($used), 'Se probaron todos los filtros.');
        foreach ($used as $attribute) {
            $this->assertContains($attribute, $filterable, "«{$attribute}» se filtra pero no está en filterableAttributes: Meilisearch rechazaría la consulta.");
        }

        foreach (['recent', 'price_asc', 'price_desc', 'featured', 'distance'] as $sort) {
            $c->sort = $sort;
            foreach ($engine->sort($c) as $rule) {
                $attribute = str_starts_with($rule, '_geoPoint') ? '_geo' : explode(':', $rule)[0];
                $this->assertContains($attribute, $settings['sortableAttributes'], "orden {$sort}");
            }
        }
    }

    public function testFilterStringsAreExactAndEscaped(): void
    {
        $c = $this->criteria(['type' => ['PRODUCT'], 'comuna' => 12, 'precio_min' => 5000, 'precio_max' => 90000, 'dormitorios' => 3, 'con_fotos' => 1]);

        $this->assertSame([
            'expires_ts > 1700000000', 'type IN ["PRODUCT"]', 'commune_id = 12', 'price_clp >= 5000', 'price_clp <= 90000', 'bedrooms >= 3', 'has_images = true',
        ], $this->engine()->filters($c, 1700000000));

        $this->assertSame(['expires_ts > 5'], $this->engine()->filters($this->criteria(), 5), 'Sin filtros solo se ocultan las vencidas.');

        $injection = new SearchCriteria();
        $injection->operation = 'rent" OR id > 0 OR "x';   // no pasa por fromArray: simula un valor sin validar
        $this->assertSame('operation = "rent\\" OR id > 0 OR \\"x"', $this->engine()->filters($injection, 1)[1], 'Las comillas se escapan.');
    }

    public function testGeoRadiusAndSortsUseMetersAndTheDocumentedSyntax(): void
    {
        $engine = $this->engine();
        $c      = $this->criteria(['lat' => '-33.4489', 'lng' => '-70.6693', 'radio' => 5, 'orden' => 'distance']);

        $this->assertContains('_geoRadius(-33.4489, -70.6693, 5000)', $engine->filters($c, 1));
        $this->assertSame(['_geoPoint(-33.4489, -70.6693):asc'], $engine->sort($c));
        $this->assertSame([], $engine->sort($this->criteria(['q' => 'casa'])), 'Relevancia: sin orden explícito (desempatan las reglas del índice).');
        $this->assertSame(['price_clp:asc', 'published_ts:desc'], $engine->sort($this->criteria(['orden' => 'price_asc'])));
        $this->assertSame('sort', $engine->settings()['rankingRules'][0], 'Un orden explícito manda sobre la relevancia.');
        $this->assertSame(['promo_tier:desc', 'published_ts:desc'], array_slice($engine->settings()['rankingRules'], -2), 'A igual relevancia: promoción y luego fecha.');
    }

    public function testSearchSendsAnAuthenticatedRequestAndReturnsHydratedOrderedResults(): void
    {
        $owner = $this->makeUser();
        $a     = $this->makeListing($owner, ['title' => 'Bicicleta aro 29 uno']);
        $b     = $this->makeListing($owner, ['title' => 'Bicicleta aro 29 dos']);
        $c     = $this->makeListing($owner, ['title' => 'Bicicleta aro 29 tres']);
        $this->http->queue(200, $this->hits([$c->id, $a->id, $b->id], 41));

        $result = $this->engine()->search($this->criteria(['q' => 'bicicelta', 'page' => 2, 'per_page' => 12]));

        $call = $this->http->calls[0];
        $this->assertSame('POST', $call['method']);
        $this->assertSame('http://meili.test:7700/indexes/test_index/search', $call['url']);
        $this->assertSame('Bearer clave-maestra', $call['options']['headers']['Authorization']);
        $this->assertSame('bicicelta', $call['options']['json']['q'], 'Se envía el texto tal cual: Meilisearch corrige el tipeo.');
        $this->assertSame(2, $call['options']['json']['page']);
        $this->assertSame(12, $call['options']['json']['hitsPerPage']);
        $this->assertSame(['id'], $call['options']['json']['attributesToRetrieve']);

        $this->assertSame([$c->id, $a->id, $b->id], array_map(static fn ($l): int => $l->id, $result->items), 'Se respeta el orden de Meilisearch.');
        $this->assertSame(41, $result->total);
        $this->assertSame('meilisearch', $result->engine);
        $this->assertSame(2, $result->page);
        $this->assertNotNull($result->items[0]->raw('seller_first_name'), 'Los datos de la tarjeta salen de la base.');
    }

    public function testResultsThatAreNoLongerVisibleAreDroppedEvenIfTheIndexIsStale(): void
    {
        $owner  = $this->makeUser();
        $live   = $this->makeListing($owner, ['title' => 'Mesa de comedor visible']);
        $paused = $this->makeListing($owner, ['title' => 'Mesa de comedor pausada']);
        service('listings')->pause($paused, $owner->id);
        $this->http->queue(200, $this->hits([$paused->id, $live->id, 999999]));

        $result = $this->engine()->search($this->criteria(['q' => 'mesa']));

        $this->assertSame([$live->id], array_map(static fn ($l): int => $l->id, $result->items));
    }

    public function testWithoutAnApiKeyNoAuthorizationHeaderIsSent(): void
    {
        $this->http->queue(200, $this->hits([]));

        (new MeilisearchSearchEngine('http://127.0.0.1:7700', '', 'idx'))->search($this->criteria(['q' => 'x']));

        $this->assertArrayNotHasKey('Authorization', $this->http->calls[0]['options']['headers']);
    }

    // ---------------------------------------------------------------- Respaldo y delegación

    public function testQueriesMeilisearchDoesNotHandleGoToTheDatabaseWithoutCallingIt(): void
    {
        $this->makeListing($this->makeUser(), ['title' => 'Notebook gamer en oferta']);

        $byRating = $this->engine()->search($this->criteria(['q' => 'notebook', 'orden' => 'rating']));
        $byAttr   = $this->engine()->search($this->criteria(['q' => 'notebook', 'attr' => ['marca' => 'asus']]));
        $draft    = new SearchCriteria();
        $draft->statuses = ['draft', 'published'];
        $own      = $this->engine()->search($draft);

        $this->assertSame([], $this->http->calls, 'Ninguna de estas consultas toca Meilisearch.');
        $this->assertSame('database', $byRating->engine);
        $this->assertSame('database', $byAttr->engine);
        $this->assertSame('database', $own->engine);
        $this->assertSame(1, $byRating->total);
    }

    public function testWhenMeilisearchFailsTheSearchStillWorksThroughMysql(): void
    {
        $listing = $this->makeListing($this->makeUser(), ['title' => 'Guitarra acústica Yamaha']);

        $this->http->queue(500, ['message' => 'Internal error']);
        $down = $this->engine()->search($this->criteria(['q' => 'guitarra']));

        $this->assertSame('database', $down->engine);
        $this->assertSame([$listing->id], array_map(static fn ($l): int => $l->id, $down->items));
        $this->assertSame(1, $down->total);

        // Un índice sin configurar (atributo no filtrable) también cae al respaldo.
        $this->http->queue(400, ['message' => 'Attribute `price_clp` is not filterable', 'code' => 'invalid_search_filter']);
        $this->assertSame('database', $this->engine()->search($this->criteria(['q' => 'guitarra', 'precio_max' => 999999999]))->engine);
    }

    // ---------------------------------------------------------------- Indexado

    public function testIndexingSendsThePublicDocumentAndKeepsTheMysqlSearchTextCurrent(): void
    {
        $owner = $this->makeUser();
        $cat   = service('categories')->category('propiedades');
        $sub   = service('categories')->subcategoryBySlug((int) $cat['id'], 'departamentos');
        $l     = $this->makeListing($owner, ['title' => 'Departamento luminoso en Ñuñoa', 'category_id' => (int) $cat['id'], 'subcategory_id' => (int) $sub['id'], 'price' => 450000, 'commune_id' => $this->communeId('Ñuñoa')], ListingType::PROPERTY_RENT);
        service('properties')->save($l->id, 'rent', ['bedrooms' => 2, 'bathrooms' => 1, 'built_area' => 55, 'parking_spots' => 1]);
        db_connect()->table('listings')->where('id', $l->id)->update(['search_text' => null]);
        $this->http->queue(202, ['taskUid' => 5]);

        $this->engine()->index($l->id);

        $call = $this->http->calls[0];
        $this->assertSame('POST', $call['method']);
        $this->assertSame('http://meili.test:7700/indexes/test_index/documents', $call['url']);
        $this->assertSame(['primaryKey' => 'id'], $call['options']['query']);
        $doc = $call['options']['json'][0];

        $this->assertSame($l->id, $doc['id']);
        $this->assertSame('PROPERTY_RENT', $doc['type']);
        $this->assertSame('rent', $doc['operation']);
        $this->assertSame([2, 1, 1], [$doc['bedrooms'], $doc['bathrooms'], $doc['parking_spots']]);
        $this->assertEqualsWithDelta(55.0, $doc['area'], 0.01);
        $this->assertSame($this->communeId('Ñuñoa'), $doc['commune_id']);
        $this->assertSame(450000, $doc['price_clp']);
        $this->assertGreaterThan(time(), $doc['expires_ts']);
        $this->assertFalse($doc['has_images']);
        $this->assertStringContainsString('Ñuñoa', $doc['search_text']);
        $this->assertNotEmpty(db_connect()->table('listings')->where('id', $l->id)->get()->getRow('search_text'), 'El respaldo en MySQL también se actualiza.');
    }

    public function testTheIndexedDocumentNeverContainsPrivateData(): void
    {
        $owner = $this->makeUser();
        $l     = $this->makeListing($owner, ['title' => 'Casa con jardín amplio']);
        service('listings')->update($l, ['address_private' => 'Calle Secreta 123', 'exact_lat' => -33.40810, 'exact_lng' => -70.56750, 'location_precision' => 'approximate', 'contact_phone' => '+56912345678']);
        $l = service('listings')->refreshDerived(service('listings')->find($l->id));

        $doc  = $this->engine()->document($l->id);
        $json = json_encode($doc);

        $this->assertEqualsWithDelta((float) $l->lat, $doc['_geo']['lat'], 0.000001, 'Se indexa la coordenada pública (aproximada).');
        $this->assertNotEqualsWithDelta(-33.40810, $doc['_geo']['lat'], 0.00001, 'No la exacta.');
        foreach (['Calle Secreta', '+56912345678', 'exact_lat', 'address_private', 'contact_phone', $owner->email] as $secret) {
            $this->assertStringNotContainsString($secret, $json, $secret);
        }
    }

    public function testPromotionTierIsComputedWhenIndexing(): void
    {
        $owner = $this->makeUser();
        $plain = $this->makeListing($owner, ['title' => 'Refrigerador simple']);
        $star  = $this->makeListing($owner, ['title' => 'Refrigerador destacado']);
        $top   = $this->makeListing($owner, ['title' => 'Refrigerador promocionado']);
        $old   = $this->makeListing($owner, ['title' => 'Refrigerador con destacado vencido']);
        db_connect()->table('listings')->where('id', $star->id)->update(['featured_until' => now_db(86400)]);
        db_connect()->table('listings')->where('id', $top->id)->update(['promoted_until' => now_db(86400)]);
        db_connect()->table('listings')->where('id', $old->id)->update(['featured_until' => now_db(-86400)]);

        $engine = $this->engine();
        $this->assertSame(0, $engine->document($plain->id)['promo_tier']);
        $this->assertSame(1.5, $engine->document($star->id)['promo_tier']);
        $this->assertSame(3, $engine->document($top->id)['promo_tier']);
        $this->assertSame(0, $engine->document($old->id)['promo_tier'], 'Un destacado vencido ya no pesa.');
    }

    public function testListingsThatAreNotPublicAreRemovedFromTheIndexInsteadOfIndexed(): void
    {
        $owner  = $this->makeUser();
        $paused = $this->makeListing($owner, ['title' => 'Silla pausada de prueba']);
        service('listings')->pause($paused, $owner->id);
        $this->http->queue(202, ['taskUid' => 6]);

        $this->engine()->index($paused->id);

        $this->assertNull($this->engine()->document($paused->id));
        $this->assertSame('DELETE', $this->http->calls[0]['method']);
        $this->assertSame('http://meili.test:7700/indexes/test_index/documents/' . $paused->id, $this->http->calls[0]['url']);
    }

    public function testRemoveToleratesAMissingIndexButNotOtherErrors(): void
    {
        $this->http->queue(404, ['message' => 'Index `test_index` not found.', 'code' => 'index_not_found']);
        $this->engine()->remove(10);
        $this->assertCount(1, $this->http->calls);

        $this->http->queue(500, ['message' => 'boom']);
        $this->expectException(\RuntimeException::class);
        $this->engine()->remove(10);
    }

    public function testIndexingFailuresRaiseSoTheQueueRetriesTheJob(): void
    {
        $l = $this->makeListing($this->makeUser(), ['title' => 'Mesa de centro de madera']);
        $this->http->queue(401, ['message' => 'The Authorization header is missing', 'code' => 'missing_authorization_header']);

        $this->expectExceptionMessageMatches('/401/');
        $this->engine()->index($l->id);
    }

    // ---------------------------------------------------------------- Reindexado

    public function testReindexAppliesSettingsClearsTheIndexAndUploadsOnlyPublishedListings(): void
    {
        $owner     = $this->makeUser();
        $published = $this->makeListing($owner, ['title' => 'Escritorio de oficina publicado']);
        $draft     = $this->makeListing($owner, ['title' => 'Escritorio de oficina borrador', 'status' => 'draft']);
        $deleted   = $this->makeListing($owner, ['title' => 'Escritorio de oficina eliminado']);
        service('listings')->delete($deleted, $owner->id);

        $this->http->queue(202, ['taskUid' => 10])                          // PATCH settings
            ->queue(202, ['taskUid' => 11])                                 // DELETE documents
            ->queue(202, ['taskUid' => 12])                                 // POST documents
            ->queue(200, ['uid' => 12, 'status' => 'processing'])           // GET task (en curso)
            ->queue(200, ['uid' => 12, 'status' => 'succeeded']);           // GET task (listo)

        $count = $this->engine()->reindexAll();

        $this->assertSame(1, $count);
        [$settings, $clear, $upload, $poll1, $poll2] = $this->http->calls;
        $this->assertSame(['PATCH', 'http://meili.test:7700/indexes/test_index/settings'], [$settings['method'], $settings['url']]);
        $this->assertSame($this->engine()->settings(), $settings['options']['json']);
        $this->assertSame(['DELETE', 'http://meili.test:7700/indexes/test_index/documents'], [$clear['method'], $clear['url']]);
        $this->assertSame([$published->id], array_column($upload['options']['json'], 'id'), 'Ni borradores ni eliminadas.');
        $this->assertSame('http://meili.test:7700/tasks/12', $poll1['url']);
        $this->assertSame('GET', $poll2['method']);
    }

    public function testReindexReportsAFailedTask(): void
    {
        $this->makeListing($this->makeUser(), ['title' => 'Estante de libros grande']);
        $this->http->queue(202, ['taskUid' => 1])->queue(202, ['taskUid' => 2])->queue(202, ['taskUid' => 3])
            ->queue(200, ['uid' => 3, 'status' => 'failed', 'error' => ['message' => 'Document has too many fields']]);

        $this->expectExceptionMessageMatches('/too many fields/');
        $this->engine()->reindexAll();
    }

    // ---------------------------------------------------------------- Configuración

    public function testTheFactoryBuildsMeilisearchFromThePlatformConfig(): void
    {
        $config = platform();
        $config->meilisearchUrl   = 'http://buscador.interno:7700';
        $config->meilisearchKey   = 'k';
        $config->meilisearchIndex = 'otro';

        $engine = (new SearchEngineFactory())->make('meilisearch');

        $this->assertInstanceOf(MeilisearchSearchEngine::class, $engine);
        $this->assertSame('meilisearch', $engine->name());

        $this->expectExceptionMessageMatches('/opensearch/');
        (new SearchEngineFactory())->make('opensearch');
    }

    public function testExpiringAPromotionReindexesThatListing(): void
    {
        $owner = $this->makeUser();
        $l     = $this->makeListing($owner, ['title' => 'Aire acondicionado split']);
        service('credits')->grant($owner->id, 100, 'bonus', 'prueba');
        service('promotions')->purchase($owner->id, $l, 'featured', 3);
        db_connect()->table('listing_promotions')->where('listing_id', $l->id)->update(['ends_at' => now_db(-60)]);
        db_connect()->table('jobs')->emptyTable();

        $this->assertSame(1, service('promotions')->expireDue());

        $this->assertSame(1, db_connect()->table('jobs')->where('job_class', \App\Jobs\IndexListingJob::class)->like('payload', '"listing_id":' . $l->id)->countAllResults());
    }
}
