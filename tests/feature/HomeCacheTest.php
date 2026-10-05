<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Test\FeatureTestTrait;
use Config\Platform;
use Tests\Support\AppTestCase;

/**
 * La portada guarda unos segundos lo que ve cualquier visitante (platform.homeCacheSeconds) y lo que es de cada persona
 * (favoritos, sesión) se resuelve aparte.
 */
final class HomeCacheTest extends AppTestCase
{
    use FeatureTestTrait;

    protected function tearDown(): void
    {
        cache()->clean();
        parent::tearDown();
    }

    public function testTheHomeDoesNotCacheAnythingWhenItIsTurnedOff(): void
    {
        config(Platform::class)->homeCacheSeconds = 0;
        $this->makeListing($this->makeUser(), ['title' => 'Bicicleta de montaña aro 29']);

        $html = (string) $this->get('/')->response()->getBody();

        $this->assertStringContainsString('Bicicleta de montaña aro 29', html_entity_decode($html, ENT_QUOTES | ENT_HTML5));
        $this->assertNull(cache('home.blocks.v1'));
    }

    public function testTheHomeServesTheCachedBlocksWithinTheTimeAndRefreshesAfterIt(): void
    {
        config(Platform::class)->homeCacheSeconds = 60;
        $owner = $this->makeUser();
        $this->makeListing($owner, ['title' => 'Bicicleta de montaña aro 29']);

        $first = html_entity_decode((string) $this->get('/')->response()->getBody(), ENT_QUOTES | ENT_HTML5);
        $this->assertStringContainsString('Bicicleta de montaña aro 29', $first);
        $this->assertNotNull(cache('home.blocks.v1'), 'La primera visita deja la portada guardada.');

        $this->makeListing($owner, ['title' => 'Notebook gamer recién publicado']);
        $second = html_entity_decode((string) $this->get('/')->response()->getBody(), ENT_QUOTES | ENT_HTML5);
        $this->assertStringNotContainsString('Notebook gamer recién publicado', $second, 'Dentro del tiempo se sirve lo guardado.');

        cache()->delete('home.blocks.v1');   // «pasó el tiempo»
        $third = html_entity_decode((string) $this->get('/')->response()->getBody(), ENT_QUOTES | ENT_HTML5);
        $this->assertStringContainsString('Notebook gamer recién publicado', $third);
    }

    public function testFavoritesAndTheSessionAreNotPartOfTheCachedContent(): void
    {
        config(Platform::class)->homeCacheSeconds = 60;
        $this->makeListing($this->makeUser(), ['title' => 'Bicicleta de montaña aro 29']);

        $this->get('/');
        $cached = cache('home.blocks.v1');

        $this->assertIsArray($cached);
        $this->assertSame(['featured', 'latest', 'requests', 'forSale', 'forRent', 'pros', 'businesses', 'plans'], array_keys($cached));
        $this->assertStringNotContainsString('user_id', json_encode(array_keys($cached)));
    }
}
