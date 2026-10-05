<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ListingType;
use Tests\Support\AppTestCase;

/**
 * Ciclo de vida de una publicación: borrador → revisión → publicada → pausada/cerrada/vencida/eliminada,
 * con las reglas de propiedad, moderación y límites del plan.
 */
final class ListingLifecycleTest extends AppTestCase
{
    /** Borrador de producto completo (con foto real) listo para enviar a publicar. */
    private function readyDraft(\App\Entities\User $owner, array $override = []): \App\Entities\Listing
    {
        $category = service('categories')->category('productos');
        $draft    = service('listings')->createDraft($owner, ListingType::PRODUCT);
        service('listings')->update($draft, $override + [
            'title' => 'Bicicleta de montaña aro 29 casi nueva', 'description' => 'Bicicleta con 21 velocidades y frenos de disco, poco uso. Incluye casco y bomba de aire para entregar lista para usar.',
            'category_id' => (int) $category['id'], 'subcategory_id' => (int) $category['subs'][0]['id'], 'commune_id' => $this->communeId('Ñuñoa'),
            'price' => 250000, 'currency' => 'CLP', 'price_mode' => 'fixed',
        ]);
        $listing = service('listings')->find($draft->id);
        service('images')->attachToListing($listing, $this->makeImageAsset($owner));

        return $listing;
    }

    public function testCleanListingIsPublishedAutomaticallyWithPlanDuration(): void
    {
        $owner  = $this->makeUser();
        $result = service('listings')->submit($this->readyDraft($owner), $owner);

        $this->assertTrue($result['ok'], implode(' | ', $result['errors']));
        $this->assertSame('published', $result['status']);

        $listing = service('listings')->find((int) db_connect()->table('listings')->where('user_id', $owner->id)->get()->getRow('id'));
        $days    = service('featureGate')->listingDurationDays($owner->id);
        $this->assertEqualsWithDelta(time() + $days * 86400, strtotime((string) $listing->raw('expires_at')), 60);
        $this->assertSame('approved', $listing->moderation_status);
    }

    public function testIncompleteListingIsNotPublishedAndExplainsWhy(): void
    {
        $owner = $this->makeUser();
        $draft = service('listings')->createDraft($owner, ListingType::PRODUCT);

        $result = service('listings')->submit($draft, $owner);

        $this->assertFalse($result['ok']);
        $this->assertGreaterThanOrEqual(4, count($result['errors']));
        $this->assertSame('draft', service('listings')->find($draft->id)->status);
    }

    public function testEmailMustBeVerifiedToPublish(): void
    {
        $owner  = $this->makeUser(['email_verified_at' => null]);
        $result = service('listings')->submit($this->readyDraft($owner), $owner);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('correo', implode(' ', $result['errors']));
    }

    public function testOnlyTheOwnerCanPublishOrEdit(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $draft = $this->readyDraft($owner);

        $this->assertFalse(service('listings')->submit($draft, $other)['ok']);
        $this->assertNull(service('listings')->findOwned($draft->id, $other->id));
        $this->assertNotNull(service('listings')->findOwned($draft->id, $owner->id));
    }

    public function testContactDataInTheDescriptionIsMaskedBeforePublishing(): void
    {
        $owner = $this->makeUser();
        $draft = $this->readyDraft($owner, ['description' => 'Excelente bicicleta, llámame al +56 9 8765 4321 o escribe a juan@example.com para coordinar la entrega.']);

        $result = service('listings')->submit($draft, $owner);
        $stored = (string) service('listings')->find($draft->id)->description;

        $this->assertNotEmpty($result['notes']);
        $this->assertStringNotContainsString('8765', $stored);
        $this->assertStringNotContainsString('juan@example.com', $stored);
        $this->assertStringContainsString('oculto', $stored);
    }

    public function testScamLikeTextIsNotPublishedAutomatically(): void
    {
        $owner = $this->makeUser();
        $draft = $this->readyDraft($owner, [
            'title' => 'iPhone 15 Pro Max sellado a mitad de precio solo hoy',
            'description' => 'Pago solo por transferencia anticipada sin ver el producto, urgente porque viajo. Escríbeme por WhatsApp, no por la plataforma. Depósito previo obligatorio.',
            'price' => 90000,
        ]);

        $result = service('listings')->submit($draft, $owner);

        $this->assertContains($result['status'], ['pending', 'rejected'], 'Una oferta con señales de estafa nunca se publica sola.');
        $this->assertNotSame('published', service('listings')->find($draft->id)->status);
    }

    public function testFreePlanLimitsActiveListingsButNotRequests(): void
    {
        $owner = $this->makeUser();
        for ($i = 1; $i <= 3; $i++) {
            $this->makeListing($owner, ['title' => "Producto número {$i} en venta"]);
        }

        $gate = service('featureGate')->canCreateListing($owner->id, ListingType::PRODUCT);
        $this->assertFalse($gate->allowed);
        $this->assertSame(3, $gate->limit);
        $this->assertTrue($gate->upgradeHelps);

        // El cuarto aviso no se puede enviar a publicar.
        $blocked = service('listings')->submit($this->readyDraft($owner), $owner);
        $this->assertFalse($blocked['ok']);

        // Las solicitudes ("estoy buscando") no consumen el cupo del plan.
        $this->assertTrue(service('featureGate')->canCreateListing($owner->id, ListingType::REQUEST)->allowed);
    }

    public function testUpgradingThePlanRaisesTheLimitImmediately(): void
    {
        $owner = $this->makeUser();
        for ($i = 1; $i <= 3; $i++) {
            $this->makeListing($owner, ['title' => "Producto número {$i} en venta"]);
        }
        $this->assertFalse(service('featureGate')->canCreateListing($owner->id)->allowed);

        $this->givePlan($owner, 'plus');

        $gate = service('featureGate')->canCreateListing($owner->id);
        $this->assertTrue($gate->allowed);
        $this->assertSame(20, $gate->limit);
    }

    public function testPauseResumeAndOwnership(): void
    {
        $owner   = $this->makeUser();
        $other   = $this->makeUser();
        $listing = $this->makeListing($owner);

        $this->assertFalse(service('listings')->pause($listing, $other->id));
        $this->assertTrue(service('listings')->pause($listing, $owner->id));
        $this->assertSame('paused', service('listings')->find($listing->id)->status);

        $paused = service('listings')->find($listing->id);
        $this->assertFalse(service('listings')->resume($paused, $other->id)['ok']);
        $this->assertTrue(service('listings')->resume($paused, $owner->id)['ok']);
        $this->assertSame('published', service('listings')->find($listing->id)->status);
    }

    public function testExpiredListingsAreClosedAndCanBeRenewedWithinTheLimit(): void
    {
        $owner   = $this->makeUser();
        $listing = $this->makeListing($owner);
        db_connect()->table('listings')->where('id', $listing->id)->update(['expires_at' => now_db(-3600)]);

        $this->assertSame(1, service('listings')->expireDue());
        $expired = service('listings')->find($listing->id);
        $this->assertSame('expired', $expired->status);

        $this->assertTrue(service('listings')->renew($expired, $owner->id)['ok']);
        $this->assertSame('published', service('listings')->find($listing->id)->status);
        $this->assertGreaterThan(time(), strtotime((string) service('listings')->find($listing->id)->raw('expires_at')));
    }

    public function testExpiredPausedListingCannotBeResumedWithoutRenewing(): void
    {
        $owner   = $this->makeUser();
        $listing = $this->makeListing($owner);
        service('listings')->pause($listing, $owner->id);
        db_connect()->table('listings')->where('id', $listing->id)->update(['expires_at' => now_db(-60)]);

        $this->assertFalse(service('listings')->resume(service('listings')->find($listing->id), $owner->id)['ok']);
    }

    public function testClosingWithABuyerOpensADealThatEnablesReviews(): void
    {
        $seller  = $this->makeUser();
        $buyer   = $this->makeUser();
        $listing = $this->makeListing($seller);

        $this->assertTrue(service('listings')->close($listing, $seller->id, $buyer->id));

        $this->assertSame('sold', service('listings')->find($listing->id)->status);
        $deal = db_connect()->table('deals')->where('listing_id', $listing->id)->get()->getRowArray();
        $this->assertSame('completed', $deal['status']);
        $this->assertTrue(service('reviews')->canReview($buyer->id, (int) $deal['id'])['ok']);
    }

    public function testRejectKeepsContentAndNotifiesTheOwner(): void
    {
        $owner   = $this->makeUser();
        $listing = $this->makeListing($owner);

        service('listings')->reject($listing, 'Incluye datos de contacto externos.', null, false);

        $row = db_connect()->table('listings')->where('id', $listing->id)->get()->getRowArray();
        $this->assertSame('rejected', $row['status']);
        $this->assertSame('Incluye datos de contacto externos.', $row['rejection_reason']);
        $this->assertNull($row['deleted_at'], 'Rechazar nunca borra el contenido.');
        $this->assertSame(1, db_connect()->table('notifications')->where(['user_id' => $owner->id, 'type' => 'listing_rejected'])->countAllResults());
    }

    public function testDeletedListingsDisappearFromTheSiteButStayRecoverable(): void
    {
        $owner   = $this->makeUser();
        $listing = $this->makeListing($owner);

        $this->assertFalse(service('listings')->delete($listing, $this->makeUser()->id), 'Un tercero no puede eliminar.');
        $this->assertTrue(service('listings')->delete($listing, $owner->id));

        $this->assertNull(service('listings')->find($listing->id));
        $this->assertNotNull(db_connect()->table('listings')->where('id', $listing->id)->get()->getRowArray(), 'La fila sigue existiendo (borrado lógico).');
    }

    public function testEditingAPublishedListingIntoAScamIsReevaluated(): void
    {
        $owner   = $this->makeUser();
        $listing = $this->makeListing($owner);
        service('listings')->update($listing, [
            'title' => 'Regalo iPhone gratis, transferencia anticipada', 'description' => 'Deposita primero por transferencia anticipada, sin ver el producto. Escríbeme por WhatsApp fuera de la plataforma. Premio garantizado.',
        ]);

        service('listings')->recheckAfterEdit(service('listings')->find($listing->id));

        $this->assertNotSame('published', service('listings')->find($listing->id)->status);
    }

    public function testViewsAreCountedOncePerSessionAndNeverForTheOwner(): void
    {
        $owner   = $this->makeUser();
        $visitor = $this->makeUser();
        $listing = $this->makeListing($owner);

        service('listings')->recordView($listing, $owner->id);
        $this->assertSame(0, (int) service('listings')->find($listing->id)->raw('views_count'));

        service('listings')->recordView($listing, $visitor->id);
        service('listings')->recordView($listing, $visitor->id);
        $this->assertSame(1, (int) service('listings')->find($listing->id)->raw('views_count'));
    }

    public function testFavoritesToggleAndKeepAnAccurateCounter(): void
    {
        $owner   = $this->makeUser();
        $fan     = $this->makeUser();
        $listing = $this->makeListing($owner);

        $this->assertSame(['favorited' => true, 'count' => 1], service('listings')->toggleFavorite($listing, $fan->id));
        $this->assertSame(['favorited' => false, 'count' => 0], service('listings')->toggleFavorite($listing, $fan->id));
        $this->assertSame([], service('listings')->favoritedIds($fan->id, [$listing->id]));
    }
}
