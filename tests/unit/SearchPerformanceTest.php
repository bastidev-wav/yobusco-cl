<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ListingType;
use App\Services\Search\SearchCriteria;
use Config\Platform;
use Tests\Support\AppTestCase;

/**
 * Mejoras de rendimiento del buscador y la portada: el conteo liviano debe contar EXACTAMENTE lo mismo que la consulta
 * completa, los totales se pueden omitir y se pueden guardar unos segundos, y los índices medidos existen.
 */
final class SearchPerformanceTest extends AppTestCase
{
    protected function tearDown(): void
    {
        cache()->clean();
        parent::tearDown();
    }

    /** Publicaciones de todos los tipos con sus datos propios (producto, propiedad, solicitud). */
    private function catalog(): void
    {
        $owner = $this->makeUser();
        $props = service('categories')->category('propiedades');
        $prod  = service('categories')->category('productos');
        $dept  = (int) service('categories')->subcategoryBySlug((int) $props['id'], 'departamentos')['id'];

        $a = $this->makeListing($owner, ['title' => 'Notebook usado', 'price' => 300000]);
        $b = $this->makeListing($owner, ['title' => 'Notebook nuevo', 'price' => 900000]);
        $this->makeListing($owner, ['title' => 'Mesa de comedor', 'price' => 120000, 'category_id' => (int) $prod['id'], 'subcategory_id' => (int) $prod['subs'][0]['id']]);
        db_connect()->table('products')->where('listing_id', $a->id)->update(['item_condition' => 'used']);
        db_connect()->table('products')->where('listing_id', $b->id)->update(['item_condition' => 'new']);

        $rentA = $this->makeListing($owner, ['title' => 'Depto arriendo centro', 'category_id' => (int) $props['id'], 'subcategory_id' => $dept, 'price' => 450000], ListingType::PROPERTY_RENT);
        $rentB = $this->makeListing($owner, ['title' => 'Depto arriendo playa', 'category_id' => (int) $props['id'], 'subcategory_id' => $dept, 'price' => 700000], ListingType::PROPERTY_RENT);
        $sale  = $this->makeListing($owner, ['title' => 'Depto venta cordillera', 'category_id' => (int) $props['id'], 'subcategory_id' => $dept, 'price' => 90000000], ListingType::PROPERTY_SALE);
        service('properties')->save($rentA->id, 'rent', ['bedrooms' => 1, 'bathrooms' => 1, 'built_area' => 40]);
        service('properties')->save($rentB->id, 'rent', ['bedrooms' => 3, 'bathrooms' => 2, 'built_area' => 95, 'parking_spots' => 2]);
        service('properties')->save($sale->id, 'sale', ['bedrooms' => 3, 'bathrooms' => 2, 'built_area' => 120, 'parking_spots' => 1]);

        $services = service('categories')->category('servicios');
        $request  = $this->makeListing($owner, ['title' => 'Busco gasfiter urgente', 'price' => null, 'price_mode' => 'on_request', 'category_id' => (int) $services['id'], 'subcategory_id' => (int) $services['subs'][0]['id']], ListingType::REQUEST);
        model(\App\Models\RequestModel::class)->insert(['listing_id' => $request->id, 'target_kind' => 'service', 'budget_min' => 10000, 'budget_max' => 50000, 'budget_currency' => 'CLP', 'urgency' => 'urgent', 'request_state' => 'open'], false);
    }

    /**
     * @return array<string, array<string, mixed>> parámetros de búsqueda
     */
    public static function filterCombinations(): array
    {
        return [
            'sin filtros'            => [[]],
            'por tipo'               => [['type' => 'PRODUCT']],
            'varios tipos'           => [['type' => ['PROPERTY_RENT', 'PROPERTY_SALE']]],
            'operación'              => [['operacion' => 'rent']],
            'dormitorios'            => [['operacion' => 'rent', 'dormitorios' => 3]],
            'baños y estacionamiento' => [['banos' => 2, 'estacionamientos' => 1]],
            'superficie'             => [['superficie_min' => 90, 'superficie_max' => 200]],
            'precio'                 => [['precio_min' => 100000, 'precio_max' => 800000]],
            'estado del producto'    => [['estado' => 'used']],
            'urgencia'               => [['urgencia' => 'urgent']],
            'combinado'              => [['type' => 'PROPERTY_RENT', 'operacion' => 'rent', 'dormitorios' => 1, 'precio_max' => 500000]],
            'destacados'             => [['destacados' => 1]],
            'con fotos'              => [['con_fotos' => 1]],
            'sin resultados'         => [['operacion' => 'rent', 'dormitorios' => 9]],
        ];
    }

    /**
     * @dataProvider filterCombinations
     *
     * @param array<string, mixed> $params
     */
    public function testTheLightweightCountMatchesTheFullQueryForEveryFilter(array $params): void
    {
        $this->catalog();

        $criteria          = SearchCriteria::fromArray($params);
        $criteria->perPage = 100;
        $result            = service('search')->search($criteria);

        $this->assertSame(count($result->items), $result->total, 'El total contado debe coincidir con las filas que devuelve la consulta completa.');
    }

    public function testPaginationKeepsTheSameTotalOnEveryPage(): void
    {
        $this->catalog();

        $one = SearchCriteria::fromArray(['per_page' => 6, 'page' => 1]);
        $two = SearchCriteria::fromArray(['per_page' => 6, 'page' => 2]);

        $first  = service('search')->search($one);
        $second = service('search')->search($two);

        $this->assertSame(7, $first->total);
        $this->assertSame($first->total, $second->total);
        $this->assertCount(6, $first->items);
        $this->assertCount(1, $second->items);
        $this->assertSame(2, $first->pages());
    }

    public function testHighlightsSkipTheTotalButReturnTheSameItems(): void
    {
        $this->catalog();

        $withTotal           = SearchCriteria::fromArray(['type' => 'PRODUCT']);
        $withoutTotal        = SearchCriteria::fromArray(['type' => 'PRODUCT']);
        $withoutTotal->withTotal = false;

        $a = service('search')->search($withTotal);
        $b = service('search')->search($withoutTotal);

        $this->assertSame(array_map(static fn ($l): int => $l->id, $a->items), array_map(static fn ($l): int => $l->id, $b->items));
        $this->assertSame(count($b->items), $b->total, 'Sin conteo, el total es lo que se trajo.');
        $this->assertNotEmpty(service('search')->highlights('latest', 8));
    }

    public function testAnEmptyHighlightStillReturnsAnEmptyListWithoutCounting(): void
    {
        $empty        = SearchCriteria::fromArray(['type' => 'JOB']);
        $empty->withTotal = false;

        $result = service('search')->search($empty);

        $this->assertSame([], $result->items);
        $this->assertSame(0, $result->total);
        $this->assertTrue($result->isEmpty());
    }

    // ---------------------------------------------------------------- Cachés

    public function testTheSearchTotalCanBeCachedForAFewSecondsAndIsPerSearch(): void
    {
        config(Platform::class)->searchCountCacheSeconds = 60;
        $owner = $this->makeUser();
        $this->makeListing($owner, ['title' => 'Silla de oficina']);

        $criteria = static fn (): SearchCriteria => SearchCriteria::fromArray(['type' => 'PRODUCT']);
        $this->assertSame(1, service('search')->search($criteria())->total);

        $this->makeListing($owner, ['title' => 'Silla gamer']);
        $this->assertSame(1, service('search')->search($criteria())->total, 'Dentro del tiempo se reutiliza el total (la lista sí se ve completa).');
        $this->assertCount(2, service('search')->search($criteria())->items);

        $services = SearchCriteria::fromArray(['type' => 'SERVICE']);
        $this->assertSame(0, service('search')->search($services)->total, 'Otra búsqueda cuenta por su cuenta.');

        config(Platform::class)->searchCountCacheSeconds = 0;
        $this->assertSame(2, service('search')->search($criteria())->total, 'Sin caché se cuenta siempre.');
    }

    public function testTheCountCacheIgnoresSortingAndPageButNotFilters(): void
    {
        config(Platform::class)->searchCountCacheSeconds = 60;
        $owner = $this->makeUser();
        $this->makeListing($owner, ['title' => 'Silla uno', 'price' => 10000]);
        $this->makeListing($owner, ['title' => 'Silla dos', 'price' => 90000]);

        $base = SearchCriteria::fromArray(['precio_max' => 50000]);
        $this->assertSame(1, service('search')->search($base)->total);

        $this->makeListing($owner, ['title' => 'Silla tres', 'price' => 20000]);

        $sorted         = SearchCriteria::fromArray(['precio_max' => 50000, 'orden' => 'price_desc', 'page' => 2]);
        $this->assertSame(1, service('search')->search($sorted)->total, 'Reordenar o paginar la misma búsqueda no vuelve a contar.');

        $other = SearchCriteria::fromArray(['precio_max' => 80000]);
        $this->assertSame(2, service('search')->search($other)->total, 'Otro filtro es otra cuenta.');
    }

    public function testTheHomePageContentIsCachedForEveryVisitorWhenEnabled(): void
    {
        config(Platform::class)->homeCacheSeconds = 60;
        $owner = $this->makeUser();
        $first = $this->makeListing($owner, ['title' => 'Bicicleta de montaña']);

        $titles = static fn (): array => array_map(static fn ($l): string => (string) $l->title, service('search')->highlights('latest', 8));
        $this->assertContains('Bicicleta de montaña', $titles());

        // La portada guarda sus bloques: lo publicado después no aparece hasta que vence el tiempo.
        $controller = new \App\Controllers\Home();
        $blocks     = (new \ReflectionMethod($controller, 'blocks'));
        $blocks->setAccessible(true);
        cache()->save('home.blocks.v1', $blocks->invoke($controller), 60);

        $this->makeListing($owner, ['title' => 'Notebook recién publicado']);
        $cached = cache('home.blocks.v1');

        $this->assertNotNull($cached);
        $this->assertNotContains('Notebook recién publicado', array_map(static fn ($l): string => (string) $l->title, $cached['latest']));
        $this->assertContains('Notebook recién publicado', $titles(), 'La búsqueda real sí lo ve de inmediato.');
        $this->assertSame($first->id, $cached['latest'][0]->id);
    }

    public function testThePerformanceIndexesAreInPlace(): void
    {
        $indexes = array_column(db_connect()->query("SELECT DISTINCT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'listings'")->getResultArray(), 'index_name');

        foreach (['listings_promoted_until_idx', 'listings_sponsored_until_idx', 'listings_visible_idx'] as $expected) {
            $this->assertContains($expected, $indexes, "Falta el índice {$expected}.");
        }

        $covered = array_column(db_connect()->query("SELECT column_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'listings' AND index_name = 'listings_visible_idx' ORDER BY seq_in_index")->getResultArray(), 'column_name');
        $this->assertSame(['status', 'deleted_at', 'expires_at', 'type', 'category_id', 'commune_id'], $covered);
    }
}
