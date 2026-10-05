<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\AppTestCase;

/**
 * Búsqueda por API: solo publicaciones visibles y datos públicos.
 *
 * Sin transacciones: el FULLTEXT de InnoDB solo indexa lo confirmado (AppTestCase limpia las tablas al terminar).
 */
final class ApiSearchHttpTest extends AppTestCase
{
    use FeatureTestTrait;

    protected bool $useTransactions = false;

    protected function setUp(): void
    {
        parent::setUp();
        cache()->clean();
    }

    protected function tearDown(): void
    {
        Services::reset();
        parent::tearDown();
    }

    private function token(): string
    {
        $user = $this->makeUser();
        service('plans')->activate($user->id, service('plans')->find('business_plus'), 'monthly', 'test', null, 0);

        return service('apiTokens')->create($user, 'Busqueda', 'read')['token'];
    }

    private function search(string $query): array
    {
        Services::resetSingle('apiTokens');
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->token()]);

        return json_decode((string) $this->get('/api/v1/search' . $query)->response()->getBody(), true) ?? [];
    }

    public function testSearchReturnsOnlyPublishedListingsWithPublicData(): void
    {
        $owner  = $this->makeUser(['first_name' => 'Ana', 'last_name' => 'Pérez']);
        $listing = $this->makeListing($owner, ['title' => 'Notebook gamer con tarjeta dedicada']);
        $paused = $this->makeListing($owner, ['title' => 'Notebook gamer pausado de prueba']);
        service('listings')->update($listing, ['address_private' => 'Calle Secreta 123', 'exact_lat' => -33.4081, 'exact_lng' => -70.5675, 'contact_phone' => '+56912345678', 'show_phone' => 1]);
        service('listings')->pause($paused, $owner->id);
        service('search')->index($listing->id);

        $result = $this->search('?q=notebook&per_page=10');
        $raw    = json_encode($result);

        $this->assertSame(1, $result['meta']['total']);
        $this->assertSame($listing->id, $result['data'][0]['id']);
        $this->assertSame('Notebook gamer con tarjeta dedicada', $result['data'][0]['title']);
        foreach (['Calle Secreta', '+56912345678', 'exact_lat', 'address_private', $owner->email, 'password'] as $secret) {
            $this->assertStringNotContainsString($secret, $raw, "No debe filtrarse «{$secret}»");
        }
    }

    public function testSearchFiltersAndPaginationWork(): void
    {
        $owner = $this->makeUser();
        $cheap = $this->makeListing($owner, ['title' => 'Silla de oficina ergonómica', 'price' => 30000]);
        $dear  = $this->makeListing($owner, ['title' => 'Silla gamer profesional', 'price' => 180000]);

        $max = $this->search('?q=silla&precio_max=50000');
        $this->assertSame([$cheap->id], array_column($max['data'], 'id'));

        $sorted = $this->search('?q=silla&orden=price_desc&per_page=6');
        $this->assertSame([$dear->id, $cheap->id], array_column($sorted['data'], 'id'));
        $this->assertSame(6, $sorted['meta']['per_page']);
    }
}
