<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ListingType;
use App\Services\Search\SearchCriteria;
use Tests\Support\AppTestCase;

/**
 * Buscador: texto (MySQL FULLTEXT), filtros, relevancia, visibilidad, intención y búsquedas sin resultados.
 *
 * No usa transacciones: InnoDB solo indexa FULLTEXT al confirmar. AppTestCase limpia las tablas al terminar.
 */
final class SearchTest extends AppTestCase
{
    protected bool $useTransactions = false;

    /** @return list<int> ids de publicaciones encontradas */
    private function ids(array $params): array
    {
        return array_map(static fn ($l): int => $l->id, service('search')->search(SearchCriteria::fromArray($params))->items);
    }

    public function testFindsByKeywordIgnoringAccentsAndCase(): void
    {
        $owner = $this->makeUser();
        $camera = $this->makeListing($owner, ['title' => 'Cámara fotográfica Sony A7 con lente']);
        $this->makeListing($owner, ['title' => 'Bicicleta de montaña aro 29']);

        $this->assertSame([$camera->id], $this->ids(['q' => 'camara']));
        $this->assertSame([$camera->id], $this->ids(['q' => 'CÁMARA SONY']));
    }

    public function testOnlyPublishedAndNonExpiredListingsAreVisible(): void
    {
        $owner     = $this->makeUser();
        $published = $this->makeListing($owner, ['title' => 'Notebook gamer publicado ahora']);
        $paused    = $this->makeListing($owner, ['title' => 'Notebook gamer pausado hoy']);
        $rejected  = $this->makeListing($owner, ['title' => 'Notebook gamer rechazado ayer']);
        $expired   = $this->makeListing($owner, ['title' => 'Notebook gamer vencido antes']);
        $deleted   = $this->makeListing($owner, ['title' => 'Notebook gamer eliminado ya']);
        $draft     = $this->makeListing($owner, ['title' => 'Notebook gamer borrador nuevo', 'status' => 'draft']);
        service('listings')->pause($paused, $owner->id);
        service('listings')->reject($rejected, 'Motivo', null, false);
        db_connect()->table('listings')->where('id', $expired->id)->update(['expires_at' => now_db(-60)]);
        service('listings')->delete($deleted, $owner->id);

        $this->assertSame([$published->id], $this->ids(['q' => 'notebook gamer']));
        $this->assertNotContains($draft->id, $this->ids(['q' => 'notebook']));
    }

    public function testTitleMatchesRankAboveDescriptionMatches(): void
    {
        $owner = $this->makeUser();
        $byDescription = $this->makeListing($owner, ['title' => 'Mueble de living en buen estado', 'description' => 'Excelente mueble, ideal junto a una guitarra o cualquier instrumento de la casa familiar.']);
        $byTitle       = $this->makeListing($owner, ['title' => 'Guitarra acústica Yamaha con funda', 'description' => 'Instrumento en perfecto estado, cuerdas nuevas y afinador incluido en la venta.']);

        $ids = $this->ids(['q' => 'guitarra']);

        $this->assertSame($byTitle->id, $ids[0]);
        $this->assertContains($byDescription->id, $ids);
    }

    public function testFeaturedListingsRankFirstWhenRelevanceIsSimilar(): void
    {
        $owner  = $this->makeUser();
        $normal = $this->makeListing($owner, ['title' => 'Refrigerador No Frost Samsung 300 litros']);
        $star   = $this->makeListing($owner, ['title' => 'Refrigerador No Frost LG 300 litros']);
        db_connect()->table('listings')->where('id', $star->id)->update(['featured_until' => now_db(86400)]);

        $this->assertSame($star->id, $this->ids(['q' => 'refrigerador no frost'])[0]);
        $this->assertContains($normal->id, $this->ids(['q' => 'refrigerador no frost']));
    }

    public function testFiltersByTypeCommunePriceAndSort(): void
    {
        $owner  = $this->makeUser();
        $cheap  = $this->makeListing($owner, ['title' => 'Silla de oficina ergonómica', 'price' => 30000, 'commune_id' => $this->communeId('Concepción')]);
        $dear   = $this->makeListing($owner, ['title' => 'Silla gamer profesional', 'price' => 180000, 'commune_id' => $this->communeId('Santiago')]);
        $service = $this->makeListing($owner, ['title' => 'Reparación de sillas a domicilio', 'price' => 20000, 'commune_id' => $this->communeId('Concepción')], ListingType::SERVICE);

        $this->assertEqualsCanonicalizing([$cheap->id, $dear->id, $service->id], $this->ids(['q' => 'silla']) + $this->ids(['q' => 'sillas']) ?: $this->ids(['q' => 'silla']));
        $this->assertSame([$cheap->id], $this->ids(['q' => 'silla', 'type' => 'PRODUCT', 'comuna' => $this->communeId('Concepción')]));
        $this->assertSame([$dear->id], $this->ids(['q' => 'silla', 'type' => 'PRODUCT', 'precio_min' => 100000]));
        $this->assertSame([$cheap->id], $this->ids(['q' => 'silla', 'type' => 'PRODUCT', 'precio_max' => 50000]));
        $this->assertSame([$cheap->id, $dear->id], $this->ids(['q' => 'silla', 'type' => 'PRODUCT', 'orden' => 'price_asc']));
        $this->assertSame([$dear->id, $cheap->id], $this->ids(['q' => 'silla', 'type' => 'PRODUCT', 'orden' => 'price_desc']));
    }

    public function testPropertyFiltersOperationBedroomsAndArea(): void
    {
        $owner = $this->makeUser();
        $cat   = service('categories')->category('propiedades');
        $sub   = (int) service('categories')->subcategoryBySlug((int) $cat['id'], 'departamentos')['id'];
        $rent  = $this->makeListing($owner, ['title' => 'Departamento amoblado en arriendo', 'category_id' => (int) $cat['id'], 'subcategory_id' => $sub, 'price' => 500000], ListingType::PROPERTY_RENT);
        $sale  = $this->makeListing($owner, ['title' => 'Departamento nuevo en venta', 'category_id' => (int) $cat['id'], 'subcategory_id' => $sub, 'price' => 90000000], ListingType::PROPERTY_SALE);
        service('properties')->save($rent->id, 'rent', ['bedrooms' => 2, 'bathrooms' => 1, 'built_area' => 55]);
        service('properties')->save($sale->id, 'sale', ['bedrooms' => 3, 'bathrooms' => 2, 'built_area' => 90]);

        $this->assertSame([$rent->id], $this->ids(['operacion' => 'rent']));
        $this->assertSame([$sale->id], $this->ids(['operacion' => 'sale']));
        $this->assertSame([$sale->id], $this->ids(['q' => 'departamento', 'dormitorios' => 3]));
        $this->assertSame([$sale->id], $this->ids(['q' => 'departamento', 'superficie_min' => 80]));
    }

    public function testUnknownFilterValuesAreIgnoredNotErrors(): void
    {
        $this->makeListing($this->makeUser(), ['title' => 'Mesa de comedor de madera']);

        $this->assertCount(1, $this->ids(['q' => 'mesa', 'type' => 'NO_EXISTE', 'orden' => 'hackeado', 'comuna' => 'abc', 'precio_min' => 'xyz', 'per_page' => 9999]));
    }

    public function testSearchIsSafeAgainstFulltextOperatorsAndSqlInjection(): void
    {
        $this->makeListing($this->makeUser(), ['title' => 'Mesa de comedor de madera']);

        foreach (['+mesa -madera ~"(*', '"mesa', 'mesa*', "mesa' OR '1'='1", "'; DROP TABLE listings;--", '<script>alert(1)</script>', '@#$%^&', str_repeat('a', 500)] as $q) {
            $result = service('search')->search(SearchCriteria::fromArray(['q' => $q]));
            $this->assertIsInt($result->total, $q);
        }

        $this->assertSame(1, db_connect()->table('listings')->countAllResults(), 'La tabla sigue intacta.');
    }

    public function testNoResultsIsReportedAndLoggedForDemandAnalysis(): void
    {
        $this->makeListing($this->makeUser(), ['title' => 'Mesa de comedor de madera']);

        $r = service('search')->searchFromRequest(['q' => 'telescopio astronómico profesional']);

        $this->assertSame(0, $r['result']->total);
        $log = db_connect()->table('search_logs')->get()->getRowArray();
        $this->assertSame(0, (int) $log['results_count']);
        $this->assertNotEmpty($log['normalized']);

        service('search')->markConverted((int) $r['log_id']);
        $this->assertSame(1, (int) db_connect()->table('search_logs')->where('id', $r['log_id'])->get()->getRow('converted_to_request'));
    }

    public function testPublicCardsNeverExposePrivateColumns(): void
    {
        $owner   = $this->makeUser();
        $listing = $this->makeListing($owner, ['title' => 'Casa con jardín amplio']);
        service('listings')->update($listing, ['address_private' => 'Calle Secreta 123', 'exact_lat' => -33.4, 'exact_lng' => -70.6, 'contact_phone' => '+56912345678']);
        service('search')->index($listing->id);

        $item = service('search')->search(SearchCriteria::fromArray(['q' => 'casa jardin']))->items[0];

        $this->assertStringNotContainsString('Calle Secreta', json_encode($item->toArray()));
        $this->assertArrayNotHasKey('exact_lat', $item->toArray());
        $this->assertArrayNotHasKey('address_private', $item->toArray());
    }

    // ---------------------------------------------------------------- Intención (reglas)

    public function testIntentExtractsLocationOperationRoomsAndBudget(): void
    {
        $intent = service('searchIntent')->parse('departamento 2 dormitorios en arriendo en Ñuñoa hasta 600 mil');

        $this->assertSame('rent', $intent->operation);
        $this->assertSame(2, $intent->bedrooms);
        $this->assertSame($this->communeId('Ñuñoa'), $intent->communeId);
        $this->assertSame(600000, $intent->priceMax);
        $this->assertTrue($intent->hasStructure());
        $this->assertGreaterThan(0.6, $intent->confidence);
    }

    public function testIntentUnderstandsServicesAndCommunesWithoutAccents(): void
    {
        $intent = service('searchIntent')->parse('electricista en providencia');

        $this->assertSame($this->communeId('Providencia'), $intent->communeId);
        $this->assertNotNull($intent->categorySlug);
    }

    public function testIntentDetectsWhenSomeoneWantsToPublishInsteadOfSearch(): void
    {
        $this->assertSame('offer', service('searchIntent')->parse('quiero vender mi bicicleta')->intent);
        $this->assertSame('find', service('searchIntent')->parse('bicicleta aro 29')->intent);
    }

    public function testIntentParsesCompactNotationAndNumberWords(): void
    {
        $compact = service('searchIntent')->parse('depto 3d2b en venta santiago');
        $this->assertSame(3, $compact->bedrooms);
        $this->assertSame(2, $compact->bathrooms);
        $this->assertSame('sale', $compact->operation);

        $this->assertSame(2, service('searchIntent')->parse('casa dos dormitorios')->bedrooms);
    }

    public function testStrictInterpretationFallsBackToTheOriginalTextWhenItFindsNothing(): void
    {
        $this->makeListing($this->makeUser(), ['title' => 'Guitarra eléctrica Fender en Concepción', 'commune_id' => $this->communeId('Concepción')]);

        // La interpretación pide la comuna Temuco (no hay nada allí), pero el texto original sí encuentra algo.
        $r = service('search')->searchFromRequest(['q' => 'guitarra fender temuco']);

        $this->assertGreaterThanOrEqual(1, $r['result']->total);
    }

    public function testSuggestionsReturnCategoriesAndCommunes(): void
    {
        $this->makeListing($this->makeUser(), ['title' => 'Guitarra acústica Yamaha']);

        $items = service('search')->suggest('guit');
        $this->assertIsArray($items);

        $communes = service('search')->suggest('tucap');
        $this->assertContains('Tucapel', array_column($communes, 'label'));
    }
}
