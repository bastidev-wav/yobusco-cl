<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ListingType;
use Tests\Support\AppTestCase;

/**
 * Interacción entre usuarios: reportes, chat, cotizaciones, operaciones y reseñas.
 */
final class EngagementTest extends AppTestCase
{
    // ---------------------------------------------------------------- Reportes

    public function testReportingYourOwnListingIsRejected(): void
    {
        $owner   = $this->makeUser();
        $listing = $this->makeListing($owner);

        $result = service('reports')->create($owner, 'listing', $listing->id, 'spam');

        $this->assertFalse($result['ok']);
        $this->assertSame(0, db_connect()->table('reports')->countAllResults());
    }

    public function testInvalidReasonsAndTargetsAreRejected(): void
    {
        $user    = $this->makeUser();
        $listing = $this->makeListing($this->makeUser());

        $this->assertFalse(service('reports')->create($user, 'listing', $listing->id, 'inventado')['ok']);
        $this->assertFalse(service('reports')->create($user, 'tabla', $listing->id, 'spam')['ok']);
        $this->assertFalse(service('reports')->create($user, 'listing', 999999, 'spam')['ok']);
    }

    public function testRepeatedReportsFromDifferentUsersHideTheListingForReview(): void
    {
        $listing = $this->makeListing($this->makeUser());
        $threshold = config('Platform')->reportsAutoHideThreshold;

        for ($i = 0; $i < $threshold; $i++) {
            $this->assertTrue(service('reports')->create($this->makeUser(), 'listing', $listing->id, 'scam', 'Pide pago anticipado')['ok']);
        }

        $fresh = service('listings')->find($listing->id);
        $this->assertSame('pending', $fresh->status, 'Con suficientes reportes distintos la publicación sale del sitio hasta ser revisada.');
        $this->assertSame($threshold, (int) $fresh->raw('reports_count'));
        $this->assertGreaterThan(0, db_connect()->table('moderation_queue')->where(['item_type' => 'listing', 'item_id' => $listing->id])->countAllResults());
    }

    public function testASingleUserCannotMassReportToHideSomeonesListing(): void
    {
        $listing  = $this->makeListing($this->makeUser());
        $reporter = $this->makeUser();

        for ($i = 0; $i < 5; $i++) {
            service('reports')->create($reporter, 'listing', $listing->id, 'spam');
        }

        $this->assertSame('published', service('listings')->find($listing->id)->status);
    }

    public function testDismissingReportsRestoresAHiddenListing(): void
    {
        $staff   = $this->makeUser([], 'MODERATOR');
        $listing = $this->makeListing($this->makeUser());
        $ids     = [];
        for ($i = 0; $i < config('Platform')->reportsAutoHideThreshold; $i++) {
            $ids[] = service('reports')->create($this->makeUser(), 'listing', $listing->id, 'other')['id'];
        }
        $this->assertSame('pending', service('listings')->find($listing->id)->status);

        foreach ($ids as $id) {
            service('reports')->resolve($id, 'dismissed', $staff->id, 'Sin infracción');
        }

        $this->assertSame('published', service('listings')->find($listing->id)->status);
    }

    // ---------------------------------------------------------------- Chat

    public function testChatConversationIsReusedAndOnlyParticipantsCanSend(): void
    {
        $a        = $this->makeUser();
        $b        = $this->makeUser();
        $stranger = $this->makeUser();
        $listing  = $this->makeListing($b);

        $first  = service('chat')->start($a, $b->id, $listing);
        $second = service('chat')->start($a, $b->id, $listing);
        $this->assertSame($first['conversation']->id, $second['conversation']->id);

        $this->assertTrue(service('chat')->send($first['conversation'], $a, 'text', ['body' => 'Hola, ¿sigue disponible?'])['ok']);
        $this->assertFalse(service('chat')->send($first['conversation'], $stranger, 'text', ['body' => 'Intruso'])['ok']);
        $this->assertNull(service('chat')->find($first['conversation']->id, $stranger->id), 'Un tercero no puede abrir la conversación.');
    }

    public function testCannotChatWithYourselfNorWithAnUnavailableUser(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser(['status' => 'suspended']);

        $this->assertFalse(service('chat')->start($a, $a->id)['ok']);
        $this->assertFalse(service('chat')->start($a, $b->id)['ok']);
    }

    public function testBlockedUsersCannotMessageEachOther(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        $conversation = service('chat')->start($a, $b->id)['conversation'];

        service('chat')->block($b->id, $a->id, 'Acoso');

        $this->assertFalse(service('chat')->send($conversation, $a, 'text', ['body' => 'Hola'])['ok']);
        $this->assertFalse(service('chat')->send($conversation, $b, 'text', ['body' => 'Hola'])['ok']);
        $this->assertFalse(service('chat')->start($a, $b->id)['ok']);

        service('chat')->unblock($b->id, $a->id);
        $this->assertTrue(service('chat')->send($conversation, $a, 'text', ['body' => 'Hola otra vez'])['ok']);
    }

    public function testChatEscapesHtmlAndFlagsOffPlatformPaymentRequests(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        $conversation = service('chat')->start($a, $b->id)['conversation'];

        $sent = service('chat')->send($conversation, $a, 'text', ['body' => '<script>alert(1)</script>Hola']);
        $this->assertTrue($sent['ok']);
        $this->assertStringNotContainsString('<script>', (string) $sent['message']['body']);

        $risky = service('chat')->send($conversation, $a, 'text', ['body' => 'Deposita por transferencia anticipada y hablamos por WhatsApp, fuera de la plataforma']);
        if ($risky['ok']) {
            $this->assertNotNull($risky['message']['warning'], 'Un mensaje riesgoso debe llegar con advertencia de seguridad.');
        } else {
            $this->assertStringContainsString('políticas', $risky['error']);
        }
    }

    public function testOffersNeedAValidAmountAndDatesMustBeInTheFuture(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        $c = service('chat')->start($a, $b->id)['conversation'];

        $this->assertFalse(service('chat')->send($c, $a, 'offer', ['amount' => 'mucho'])['ok']);
        $this->assertFalse(service('chat')->send($c, $a, 'offer', ['amount' => '-5'])['ok']);
        $this->assertTrue(service('chat')->send($c, $a, 'offer', ['amount' => '250.000', 'currency' => 'CLP'])['ok']);
        $this->assertFalse(service('chat')->send($c, $a, 'date', ['datetime' => '2020-01-01 10:00'])['ok']);
        $this->assertFalse(service('chat')->send($c, $a, 'location', ['lat' => 40.4, 'lng' => -3.7])['ok'], 'Solo se aceptan ubicaciones dentro de Chile.');
        $this->assertFalse(service('chat')->send($c, $a, 'system', ['body' => 'falso mensaje del sistema'])['ok'], 'Los mensajes de sistema no se pueden falsificar.');
    }

    public function testUnreadCountersAndReadReceipts(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        $c = service('chat')->start($a, $b->id)['conversation'];

        service('chat')->send($c, $a, 'text', ['body' => 'Uno']);
        service('chat')->send($c, $a, 'text', ['body' => 'Dos']);
        $this->assertSame(2, service('chat')->unreadTotal($b->id));
        $this->assertSame(0, service('chat')->unreadTotal($a->id));

        service('chat')->messagesAfter($c, $b->id, 0);
        $this->assertSame(0, service('chat')->unreadTotal($b->id));
    }

    // ---------------------------------------------------------------- Cotizaciones y operaciones

    private function makeRequest(\App\Entities\User $owner): \App\Entities\Listing
    {
        $services = service('categories')->category('servicios');
        $listing  = $this->makeListing($owner, ['title' => 'Busco electricista para instalar tablero', 'price' => null, 'price_mode' => 'on_request', 'category_id' => (int) $services['id'], 'subcategory_id' => (int) $services['subs'][0]['id']], ListingType::REQUEST);
        model(\App\Models\RequestModel::class)->insert(['listing_id' => $listing->id, 'target_kind' => 'service', 'budget_min' => 100000, 'budget_max' => 300000, 'budget_currency' => 'CLP', 'urgency' => 'normal', 'request_state' => 'open'], false);

        return $listing;
    }

    public function testOnlyProfessionalsCanQuoteAndNeverTheirOwnRequest(): void
    {
        $requester = $this->makeUser();
        $plain     = $this->makeUser();
        $pro       = $this->makeUser([], 'PROFESSIONAL');
        $request   = $this->makeRequest($requester);
        $input     = ['price' => '150.000', 'description' => 'Puedo instalar el tablero con materiales certificados y garantía de seis meses.'];

        $this->assertFalse(service('quotes')->send($plain, $request, $input)['ok'], 'Un usuario sin perfil profesional no cotiza.');
        $this->assertTrue(service('quotes')->send($pro, $request, $input)['ok']);

        $ownRequester = $this->makeUser([], 'PROFESSIONAL');
        $own = $this->makeRequest($ownRequester);
        $this->assertFalse(service('quotes')->send($ownRequester, $own, $input)['ok'], 'No se puede cotizar la propia solicitud.');
    }

    public function testQuoteValidationAndMonthlyLimit(): void
    {
        $requester = $this->makeUser();
        $pro       = $this->makeUser([], 'PROFESSIONAL');
        $good      = 'Puedo realizar el trabajo completo con materiales incluidos y entrega en tres días.';

        $this->assertArrayHasKey('price', service('quotes')->send($pro, $this->makeRequest($requester), ['price' => 'gratis', 'description' => $good])['errors']);
        $this->assertArrayHasKey('description', service('quotes')->send($pro, $this->makeRequest($requester), ['price' => '1000', 'description' => 'corta'])['errors']);

        // El plan gratuito permite pocas cotizaciones al mes.
        $limit = service('featureGate')->canSendQuote($pro->id)->limit;
        for ($i = 0; $i < $limit; $i++) {
            $this->assertTrue(service('quotes')->send($pro, $this->makeRequest($requester), ['price' => '50000', 'description' => $good])['ok'], "Cotización {$i}");
        }
        $blocked = service('quotes')->send($pro, $this->makeRequest($requester), ['price' => '50000', 'description' => $good]);
        $this->assertFalse($blocked['ok']);
        $this->assertStringContainsString('cotizaciones', implode(' ', $blocked['errors']));

        $this->givePlan($pro, 'pro');
        $this->assertTrue(service('quotes')->send($pro, $this->makeRequest($requester), ['price' => '50000', 'description' => $good])['ok'], 'Un plan superior levanta el límite.');
    }

    public function testContactDataIsHiddenInsideQuotes(): void
    {
        $pro     = $this->makeUser([], 'PROFESSIONAL');
        $request = $this->makeRequest($this->makeUser());

        $quote = service('quotes')->send($pro, $request, ['price' => '120000', 'description' => 'Excelente precio, escríbeme directo al +56 9 7777 8888 o a maestro@example.com y cerramos hoy.'])['quote'];

        $this->assertStringNotContainsString('7777', (string) $quote->description);
        $this->assertStringNotContainsString('maestro@example.com', (string) $quote->description);
    }

    public function testAcceptingAQuoteRejectsTheOthersAndOpensADeal(): void
    {
        $requester = $this->makeUser();
        $proA      = $this->makeUser([], 'PROFESSIONAL');
        $proB      = $this->makeUser([], 'PROFESSIONAL');
        $request   = $this->makeRequest($requester);
        $text      = 'Realizo la instalación completa con garantía y entrega en una semana, materiales incluidos.';

        $a = service('quotes')->send($proA, $request, ['price' => '200000', 'description' => $text])['quote'];
        $b = service('quotes')->send($proB, $request, ['price' => '180000', 'description' => $text])['quote'];

        $this->assertFalse(service('quotes')->accept($a, $this->makeUser()->id)['ok'], 'Solo el dueño de la solicitud acepta.');
        $this->assertTrue(service('quotes')->accept($a, $requester->id)['ok']);

        $this->assertSame('accepted', service('quotes')->find($a->id)->status);
        $this->assertSame('rejected', service('quotes')->find($b->id)->status);
        $deal = db_connect()->table('deals')->where('quote_id', $a->id)->get()->getRowArray();
        $this->assertSame((int) $proA->id, (int) $deal['seller_id']);
        $this->assertSame((int) $requester->id, (int) $deal['buyer_id']);
        $this->assertFalse(service('quotes')->accept($b, $requester->id)['ok'], 'Una cotización ya rechazada no se puede aceptar.');
    }

    // ---------------------------------------------------------------- Reseñas

    private function completedDeal(): array
    {
        $seller = $this->makeUser();
        $buyer  = $this->makeUser();
        $deal   = service('deals')->openForListing($this->makeListing($seller), $seller->id, $buyer->id, true);

        return [$seller, $buyer, $deal];
    }

    public function testOnlyParticipantsOfACompletedDealCanReviewOnce(): void
    {
        [$seller, $buyer, $deal] = $this->completedDeal();
        $stranger = $this->makeUser();

        $this->assertFalse(service('reviews')->canReview($stranger->id, $deal->id)['ok']);
        $this->assertTrue(service('reviews')->create($buyer->id, $deal->id, ['rating' => 5, 'comment' => 'Todo perfecto, muy puntual.'])['ok']);
        $this->assertFalse(service('reviews')->create($buyer->id, $deal->id, ['rating' => 1])['ok'], 'Solo una reseña por operación.');
        $this->assertTrue(service('reviews')->create($seller->id, $deal->id, ['rating' => 4])['ok'], 'La contraparte puede calificar también.');
    }

    public function testNobodyCanReviewThemselvesOrAnOpenDeal(): void
    {
        $user = $this->makeUser();
        $self = db_connect()->table('deals')->insert(['seller_id' => $user->id, 'buyer_id' => $user->id, 'amount' => 1000, 'currency' => 'CLP', 'status' => 'completed', 'created_at' => now_db(), 'updated_at' => now_db()]);
        $selfDealId = (int) db_connect()->insertID();
        $this->assertTrue($self);
        $this->assertFalse(service('reviews')->canReview($user->id, $selfDealId)['ok'], 'No existe forma de autocalificarse.');

        $seller = $this->makeUser();
        $buyer  = $this->makeUser();
        $open   = service('deals')->openForListing($this->makeListing($seller), $seller->id, $buyer->id, false);
        $this->assertFalse(service('reviews')->canReview($buyer->id, $open->id)['ok'], 'Hasta completar la operación no hay reseñas.');
    }

    public function testReviewRatingIsValidatedAndAveragesAreRecomputed(): void
    {
        [$seller, $buyer, $deal] = $this->completedDeal();

        $this->assertArrayHasKey('rating', service('reviews')->create($buyer->id, $deal->id, ['rating' => 9])['errors']);
        $this->assertArrayHasKey('quality', service('reviews')->create($buyer->id, $deal->id, ['rating' => 5, 'quality' => 'x'])['errors']);
        $this->assertTrue(service('reviews')->create($buyer->id, $deal->id, ['rating' => 4, 'quality' => 4])['ok']);

        $summary = service('reviews')->summary($seller->id);
        $this->assertSame(1, $summary['count']);
        $this->assertSame(4.0, $summary['avg']);
        $this->assertEqualsWithDelta(4.0, (float) service('users')->profile($seller->id)['rating_avg'], 0.01);
    }

    public function testOnlyTheReviewedUserCanReplyAndHtmlIsStripped(): void
    {
        [$seller, $buyer, $deal] = $this->completedDeal();
        $review = service('reviews')->create($buyer->id, $deal->id, ['rating' => 3, 'comment' => 'Regular'])['review'];

        $this->assertFalse(service('reviews')->reply($review->id, $buyer->id, 'Me respondo solo'));
        $this->assertTrue(service('reviews')->reply($review->id, $seller->id, '<b>Gracias</b> por tu comentario'));

        $stored = db_connect()->table('reviews')->where('id', $review->id)->get()->getRowArray();
        $this->assertStringNotContainsString('<b>', (string) $stored['reply']);
    }
}
