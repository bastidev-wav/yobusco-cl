<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ListingType;
use App\Libraries\Geo;
use Tests\Support\AppTestCase;

/**
 * Catálogo geográfico y de categorías (administrables) y módulo inmobiliario con ubicación protegida.
 */
final class CatalogAndPropertyTest extends AppTestCase
{
    // ---------------------------------------------------------------- Geografía de Chile

    public function testChileIsFullyCovered(): void
    {
        $geo = service('geo');

        $this->assertCount(16, $geo->regions());
        $this->assertCount(346, $geo->communes(), 'Chile tiene 346 comunas: no puede faltar ninguna (p. ej. Tucapel).');
    }

    public function testCommunesPerRegionMatchTheOfficialCount(): void
    {
        $official = ['Arica y Parinacota' => 4, 'Tarapacá' => 7, 'Antofagasta' => 9, 'Atacama' => 9, 'Coquimbo' => 15, 'Valparaíso' => 38, 'Metropolitana de Santiago' => 52,
            "Libertador General Bernardo O'Higgins" => 33, 'Maule' => 30, 'Ñuble' => 21, 'Biobío' => 33, 'La Araucanía' => 32, 'Los Ríos' => 12, 'Los Lagos' => 30, 'Aysén' => 10, 'Magallanes y de la Antártica Chilena' => 11];

        $geo = service('geo');
        foreach ($geo->regions() as $region) {
            $this->assertSame($official[$region['name']], count($geo->communesOfRegion((int) $region['id'])), $region['name']);
        }
    }

    public function testEveryCommuneHasProvinceCoordinatesInsideChileAndUniqueSlug(): void
    {
        $slugs = [];
        foreach (service('geo')->communes() as $c) {
            $this->assertNotEmpty($c['province'], $c['name'] . ' sin provincia');
            $this->assertTrue(Geo::isInChile((float) $c['lat'], (float) $c['lng']) || $c['name'] === 'Isla de Pascua' || $c['name'] === 'Juan Fernández' || $c['name'] === 'Antártica', $c['name'] . ' fuera de rango');
            $slugs[] = $c['slug'];
        }

        $this->assertSame(count($slugs), count(array_unique($slugs)));
    }

    public function testSpecificCommunesAreAvailable(): void
    {
        $geo = service('geo');

        foreach (['tucapel', 'natales', 'cabo-de-hornos', 'puyehue', 'alto-biobio', 'general-lagos', 'rio-ibanez', 'torres-del-paine', 'chillan-viejo', 'nunoa'] as $slug) {
            $this->assertNotNull($geo->communeBySlug($slug), $slug);
        }
        $this->assertSame('Biobío', service('geo')->regions()[(int) $geo->communeBySlug('tucapel')['region_id']]['name']);
    }

    public function testCommuneAliasesKeepTheUsualLocalityName(): void
    {
        $this->assertSame('Puerto Natales', service('geo')->communeBySlug('natales')['city']);
        $this->assertSame('Puerto Aysén', service('geo')->communeBySlug('aysen')['city']);
    }

    // ---------------------------------------------------------------- Categorías

    public function testCategoriesAreAdministrableAndInvalidPairsAreRejected(): void
    {
        $categories = service('categories');
        $products   = $categories->category('productos');
        $services   = $categories->category('servicios');

        $this->assertTrue($categories->isValidPair((int) $products['id'], (int) $products['subs'][0]['id'], ListingType::PRODUCT));
        $this->assertFalse($categories->isValidPair((int) $products['id'], (int) $services['subs'][0]['id'], ListingType::PRODUCT), 'La subcategoría debe pertenecer a la categoría.');
        $this->assertFalse($categories->isValidPair((int) $products['id'], null, ListingType::SERVICE), 'Un servicio no se publica en Productos.');
        $this->assertFalse($categories->isValidPair(null, null));
    }

    public function testDeactivatedCategoriesDisappearFromTheSite(): void
    {
        $cat = service('categories')->category('otros');
        db_connect()->table('categories')->where('id', $cat['id'])->update(['is_active' => 0]);
        service('categories')->flush();

        $this->assertNull(service('categories')->category('otros'));
        $this->assertNotNull(service('categories')->category('otros', false), 'El administrador sí la sigue viendo.');
    }

    // ---------------------------------------------------------------- Propiedades

    private function propertyListing(\App\Entities\User $owner, string $op = 'sale', array $override = [], string $subSlug = 'departamentos'): \App\Entities\Listing
    {
        $category = service('categories')->category('propiedades');
        $sub      = service('categories')->subcategoryBySlug((int) $category['id'], $subSlug);

        return $this->makeListing($owner, $override + ['category_id' => (int) $category['id'], 'subcategory_id' => (int) $sub['id'], 'title' => 'Departamento 2D 1B cerca del metro'],
            $op === 'rent' ? ListingType::PROPERTY_RENT : ListingType::PROPERTY_SALE);
    }

    public function testPropertyFieldsAreValidatedAndNormalized(): void
    {
        [$data, $errors] = service('properties')->sanitize(['built_area' => '62,5', 'bedrooms' => '2', 'bathrooms' => '1', 'common_expenses' => '95.000', 'orientation' => 'N', 'condition_state' => 'used'], 'departamentos', 'sale');

        $this->assertSame([], $errors);
        $this->assertSame(62.5, $data['built_area']);
        $this->assertSame(2, $data['bedrooms']);
        $this->assertSame(95000.0, $data['common_expenses']);

        [, $errors] = service('properties')->sanitize(['bedrooms' => '99', 'year_built' => '1500', 'built_area' => 'mucho'], 'departamentos', 'sale');
        $this->assertArrayHasKey('bedrooms', $errors);
        $this->assertArrayHasKey('year_built', $errors);
        $this->assertArrayHasKey('built_area', $errors);
    }

    public function testFieldsDependOnThePropertyType(): void
    {
        $this->assertSame('land', service('properties')->kind('parcelas'));
        $this->assertFalse(service('properties')->hasRooms('terrenos'));
        $this->assertTrue(service('properties')->hasRooms('casas'));

        [$data] = service('properties')->sanitize(['bedrooms' => '3', 'has_water' => '1', 'topography' => 'flat', 'rol_sii' => '1234-56'], 'parcelas', 'sale');
        $this->assertArrayNotHasKey('bedrooms', $data, 'Un terreno no tiene dormitorios.');
        $this->assertSame(1, $data['has_water']);
        $this->assertSame('1234-56', $data['rol_sii']);
    }

    public function testRentalOnlyFieldsAreIgnoredForSales(): void
    {
        [$sale]   = service('properties')->sanitize(['deposit_months' => '2', 'pets_allowed' => 'yes'], 'casas', 'sale');
        [$rental] = service('properties')->sanitize(['deposit_months' => '2', 'pets_allowed' => 'yes', 'min_contract_months' => '12'], 'casas', 'rent');

        $this->assertArrayNotHasKey('deposit_months', $sale);
        $this->assertSame(2.0, $rental['deposit_months']);
        $this->assertSame('yes', $rental['pets_allowed']);
        $this->assertSame(12, $rental['min_contract_months']);
    }

    public function testFeaturesAreWhitelisted(): void
    {
        $listing = $this->propertyListing($this->makeUser());

        service('properties')->saveFeatures($listing->id, ['ascensor', 'piscina_comun', 'inventada', "x'; DROP TABLE users;--"]);

        $this->assertSame(['ascensor', 'piscina_comun'], service('properties')->features($listing->id));
    }

    public function testUfPricesAreConvertedToClpForFilteringAndSorting(): void
    {
        $listing = $this->propertyListing($this->makeUser(), 'sale', ['price' => 3000, 'currency' => 'UF']);

        $expected = (int) round(3000 * service('currency')->ufValue());
        $this->assertSame($expected, (int) service('listings')->find($listing->id)->raw('price_clp'));
    }

    public function testPublicLocationNeverRevealsTheExactPoint(): void
    {
        $owner   = $this->makeUser();
        $listing = $this->propertyListing($owner);
        $exact   = [-33.40810, -70.56750];
        service('listings')->update($listing, ['exact_lat' => $exact[0], 'exact_lng' => $exact[1], 'location_precision' => 'approximate', 'address_private' => 'Av. Apoquindo 1234, depto 402']);
        $listing = service('listings')->refreshDerived(service('listings')->find($listing->id));

        $this->assertNotEqualsWithDelta($exact[0], (float) $listing->lat, 0.00001);
        $this->assertLessThan(0.6, Geo::distanceKm($exact[0], $exact[1], (float) $listing->lat, (float) $listing->lng), 'El punto público sigue estando cerca (aprox.), pero no es el exacto.');

        $card = model(\App\Models\ListingModel::class, false)->cardQuery()->where('listings.id', $listing->id)->first();
        $this->assertNotNull($card);
        $row = json_encode($card->toArray());
        $this->assertStringNotContainsString('Apoquindo', $row);
        $this->assertArrayNotHasKey('exact_lat', $card->toArray());
        $this->assertArrayNotHasKey('address_private', $card->toArray());
    }

    public function testExactPrecisionIsOnlyUsedWhenTheOwnerChoosesIt(): void
    {
        $listing = $this->propertyListing($this->makeUser());
        service('listings')->update($listing, ['exact_lat' => -33.4081, 'exact_lng' => -70.5675, 'location_precision' => 'exact']);
        $listing = service('listings')->refreshDerived(service('listings')->find($listing->id));

        $this->assertEqualsWithDelta(-33.4081, (float) $listing->lat, 0.0001);

        service('listings')->update($listing, ['location_precision' => 'commune']);
        $listing = service('listings')->refreshDerived(service('listings')->find($listing->id));
        $commune = service('geo')->commune((int) $listing->commune_id);
        $this->assertLessThan(1.5, Geo::distanceKm((float) $commune['lat'], (float) $commune['lng'], (float) $listing->lat, (float) $listing->lng));
    }

    public function testPropertySummaryForCards(): void
    {
        $this->assertSame('3 dorm. · 2 baños · 120 m²', service('properties')->summary(['bedrooms' => 3, 'bathrooms' => 2, 'built_area' => 120.0]));
        $this->assertSame('1 baño · 5.000 m² terreno', service('properties')->summary(['bathrooms' => 1, 'land_area' => 5000.0]));
        $this->assertSame('', service('properties')->summary([]));
    }
}
