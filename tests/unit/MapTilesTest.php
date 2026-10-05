<?php

declare(strict_types=1);

namespace Tests\Unit;

use CodeIgniter\Test\FeatureTestTrait;
use Config\ContentSecurityPolicy;
use Config\Platform;
use Tests\Support\AppTestCase;

/**
 * Servidor de teselas del mapa configurable (platform.mapTileUrl): la página lo recibe por una metaetiqueta y la política
 * de seguridad permite imágenes solo de ese origen.
 */
final class MapTilesTest extends AppTestCase
{
    use FeatureTestTrait;

    /** @var array<string, mixed> */
    private array $original = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->original = get_object_vars(config(Platform::class));
    }

    protected function tearDown(): void
    {
        foreach ($this->original as $name => $value) {
            config(Platform::class)->{$name} = $value;
        }
        parent::tearDown();
    }

    /** @return array<string, mixed> configuración que recibe el navegador */
    private function tiles(): array
    {
        preg_match('/<meta name="yb-map-tiles" content="([^"]*)">/', map_tiles_meta(), $m);

        return json_decode(html_entity_decode($m[1] ?? '', ENT_QUOTES | ENT_HTML5), true) ?? [];
    }

    public function testByDefaultItUsesOpenStreetMap(): void
    {
        $tiles = $this->tiles();

        $this->assertSame('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', $tiles['url']);
        $this->assertSame('abc', $tiles['subdomains']);
        $this->assertSame(19, $tiles['maxZoom']);
        $this->assertStringContainsString('OpenStreetMap', $tiles['attribution']);
        $this->assertContains('https://*.tile.openstreetmap.org', (array) (new ContentSecurityPolicy())->imageSrc);
    }

    public function testAPaidProviderIsConfiguredOnlyFromTheEnvironment(): void
    {
        $config                     = config(Platform::class);
        $config->mapTileUrl         = 'https://api.maptiler.com/maps/streets-v2/{z}/{x}/{y}.png?key=PUBLICA123';
        $config->mapTileAttribution = '&copy; <a href="https://www.maptiler.com/copyright/">MapTiler</a> &copy; OpenStreetMap';
        $config->mapTileSubdomains  = '';
        $config->mapTileMaxZoom     = 20;

        $tiles = $this->tiles();
        $this->assertSame('https://api.maptiler.com/maps/streets-v2/{z}/{x}/{y}.png?key=PUBLICA123', $tiles['url']);
        $this->assertStringContainsString('MapTiler', $tiles['attribution']);
        $this->assertSame(20, $tiles['maxZoom']);

        $images = (array) (new ContentSecurityPolicy())->imageSrc;
        $this->assertContains('https://api.maptiler.com', $images);
        $this->assertNotContains('https://*.tile.openstreetmap.org', $images, 'Solo se permite el proveedor configurado.');
        $this->assertContains('data:', $images);
    }

    public function testSubdomainPlaceholdersBecomeAWildcardInThePolicy(): void
    {
        config(Platform::class)->mapTileUrl = 'https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}.png';

        $this->assertContains('https://*.basemaps.cartocdn.com', (array) (new ContentSecurityPolicy())->imageSrc);
    }

    public function testAnUnsafeOrMalformedTileUrlKeepsTheDefaultPolicy(): void
    {
        foreach (['http://tiles.example/{z}/{x}/{y}.png', 'javascript:alert(1)', 'not a url', ''] as $bad) {
            config(Platform::class)->mapTileUrl = $bad;
            $images = (array) (new ContentSecurityPolicy())->imageSrc;

            $this->assertContains('https://*.tile.openstreetmap.org', $images, "«{$bad}» no debe abrir la política a otro origen.");
            $this->assertNotContains('http://tiles.example', $images);
        }
    }

    public function testTheAttributionCannotBreakOutOfTheMetaAttribute(): void
    {
        config(Platform::class)->mapTileAttribution = '"><script>alert(1)</script>';

        $meta = map_tiles_meta();

        $this->assertStringNotContainsString('<script>', $meta);
        $this->assertSame('"><script>alert(1)</script>', $this->tiles()['attribution'], 'El valor viaja intacto, pero escapado dentro del atributo.');
    }

    public function testEveryPageCarriesTheTileSettings(): void
    {
        $html = (string) $this->get('/')->response()->getBody();

        $this->assertStringContainsString('name="yb-map-tiles"', $html);
    }
}
