<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\MailService;
use App\Services\Payments\GatewayNotConfiguredException;
use Tests\Support\AppTestCase;

/**
 * Monetización: planes, límites por plan, créditos, promociones (destacados) y pagos idempotentes.
 */
final class MonetizationTest extends AppTestCase
{
    // ---------------------------------------------------------------- Planes y límites

    public function testEveryPlanIsSeededWithTheDocumentedPricesAndLimits(): void
    {
        $plans = service('plans');

        $this->assertSame(0, $plans->find('free')->price_monthly);
        $this->assertSame(4990, $plans->find('plus')->price_monthly);
        $this->assertSame(9990, $plans->find('pro')->price_monthly);
        $this->assertTrue($plans->find('pro')->is_popular, 'PRO es el plan "Más popular".');
        $this->assertSame(24990, $plans->find('empresa')->price_monthly);
        $this->assertTrue($plans->find('business_plus')->is_custom_price);

        $this->assertSame(3, $plans->features($plans->find('free')->id)['max_active_listings']);
        $this->assertSame(20, $plans->features($plans->find('plus')->id)['max_active_listings']);
        $this->assertSame(-1, $plans->features($plans->find('pro')->id)['max_active_listings'], 'PRO: publicaciones ilimitadas.');
    }

    public function testFeaturesAreReadFromTheDatabaseNotHardcoded(): void
    {
        $user = $this->makeUser();
        $plus = service('plans')->find('plus');
        $this->givePlan($user, 'plus');
        $this->assertSame(20, service('featureGate')->limit($user->id, 'max_active_listings'));

        // El administrador cambia el límite desde el panel: el efecto es inmediato.
        db_connect()->table('plan_features')->where(['plan_id' => $plus->id, 'feature_key' => 'max_active_listings'])->update(['feature_value' => '7']);
        service('plans')->flush();

        $this->assertSame(7, service('featureGate')->limit($user->id, 'max_active_listings'));
    }

    public function testSubscribingReplacesThePreviousPlanAndCancellationKeepsBenefitsUntilTheEnd(): void
    {
        $user = $this->makeUser();
        $this->givePlan($user, 'plus');
        $this->givePlan($user, 'pro');

        $this->assertSame('pro', service('plans')->planFor($user->id)->code);
        $this->assertSame(1, db_connect()->table('subscriptions')->where('user_id', $user->id)->whereIn('status', ['active'])->countAllResults(), 'Solo una suscripción vigente por usuario.');

        $this->assertTrue(service('plans')->cancel($user->id, true));
        $this->assertSame('pro', service('plans')->planFor($user->id)->code, 'Cancelar no corta los beneficios pagados.');
        $this->assertTrue((bool) service('plans')->activeSubscription($user->id)->cancel_at_period_end);
    }

    public function testExpiredSubscriptionsFallBackToTheFreePlan(): void
    {
        $user = $this->makeUser();
        $this->givePlan($user, 'plus');
        db_connect()->table('subscriptions')->where('user_id', $user->id)->update(['current_period_end' => now_db(-20 * 86400)]);

        $result = service('plans')->processRenewals(5, 3);
        service('plans')->flush();

        $this->assertGreaterThanOrEqual(1, $result['expired']);
        $this->assertSame('free', service('plans')->planFor($user->id)->code);
    }

    public function testPlanCreditsAreGrantedOnActivation(): void
    {
        $user = $this->makeUser();
        $this->givePlan($user, 'pro');

        $this->assertSame(10, service('credits')->balance($user->id), 'El plan PRO incluye créditos mensuales.');
    }

    // ---------------------------------------------------------------- Créditos

    public function testCreditsNeverGoNegative(): void
    {
        $user = $this->makeUser();
        service('credits')->grant($user->id, 10, 'bonus', 'Bono');

        $this->assertFalse(service('credits')->spend($user->id, 11, 'Demasiado'));
        $this->assertSame(10, service('credits')->balance($user->id));
        $this->assertTrue(service('credits')->spend($user->id, 4, 'Uso'));
        $this->assertSame(6, service('credits')->balance($user->id));

        // Un ajuste negativo del administrador tampoco puede dejar saldo negativo.
        service('credits')->adjust($user->id, -50, 'Corrección', $this->makeUser([], 'ADMIN')->id);
        $this->assertSame(0, service('credits')->balance($user->id));
    }

    public function testEveryCreditMovementIsRecordedWithTheResultingBalance(): void
    {
        $user = $this->makeUser();
        service('credits')->grant($user->id, 30, 'purchase', 'Compra');
        service('credits')->spend($user->id, 12, 'Promoción');

        $rows = db_connect()->table('credit_transactions')->where('user_id', $user->id)->orderBy('id')->get()->getResultArray();
        $this->assertSame([30, -12], array_map(static fn (array $r): int => (int) $r['amount'], $rows));
        $this->assertSame([30, 18], array_map(static fn (array $r): int => (int) $r['balance_after'], $rows));
    }

    public function testPromoCodesCanBeRedeemedOncePerUserWithinTheirRules(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        $c = $this->makeUser();
        $table = db_connect()->table('promo_codes');
        $table->insert(['code' => 'BIENVENIDA', 'credits' => 25, 'max_uses' => 2, 'used_count' => 0, 'is_active' => 1, 'created_at' => now_db(), 'updated_at' => now_db()]);
        $table->insert(['code' => 'VENCIDO', 'credits' => 25, 'is_active' => 1, 'ends_at' => now_db(-86400), 'used_count' => 0, 'created_at' => now_db(), 'updated_at' => now_db()]);
        $table->insert(['code' => 'APAGADO', 'credits' => 25, 'is_active' => 0, 'used_count' => 0, 'created_at' => now_db(), 'updated_at' => now_db()]);

        $this->assertTrue(service('credits')->redeemPromo($a->id, ' bienvenida ')['ok'], 'No distingue mayúsculas ni espacios.');
        $this->assertFalse(service('credits')->redeemPromo($a->id, 'BIENVENIDA')['ok'], 'Un mismo usuario no lo canjea dos veces.');
        $this->assertTrue(service('credits')->redeemPromo($b->id, 'BIENVENIDA')['ok']);
        $this->assertFalse(service('credits')->redeemPromo($c->id, 'BIENVENIDA')['ok'], 'Se agotó el máximo de usos.');
        $this->assertFalse(service('credits')->redeemPromo($c->id, 'VENCIDO')['ok']);
        $this->assertFalse(service('credits')->redeemPromo($c->id, 'APAGADO')['ok']);
        $this->assertFalse(service('credits')->redeemPromo($c->id, 'NO-EXISTE')['ok']);
        $this->assertSame(25, service('credits')->balance($a->id));
        $this->assertSame(0, service('credits')->balance($c->id));
    }

    // ---------------------------------------------------------------- Destacados / promociones

    public function testPromotionCostAppliesThePlanDiscount(): void
    {
        $free = $this->makeUser();
        $plus = $this->makeUser();
        $pro  = $this->makeUser();
        $this->givePlan($plus, 'plus');
        $this->givePlan($pro, 'pro');
        $perDay = service('promotions')->costsPerDay()['featured'];

        $this->assertSame($perDay * 7, service('promotions')->quote($free->id, 'featured', 7)['cost']);
        $this->assertLessThan($perDay * 7, service('promotions')->quote($plus->id, 'featured', 7)['cost']);
        $this->assertLessThan(service('promotions')->quote($plus->id, 'featured', 7)['cost'], service('promotions')->quote($pro->id, 'featured', 7)['cost']);
    }

    public function testAnyPlanCanFeatureAListingWithCreditsIncludingFree(): void
    {
        $owner   = $this->makeUser();   // plan gratuito
        $listing = $this->makeListing($owner);
        service('credits')->grant($owner->id, 50, 'bonus', 'Bono');

        $result = service('promotions')->purchase($owner->id, $listing, 'featured', 7);

        $this->assertTrue($result['ok'], (string) ($result['error'] ?? ''));
        $this->assertSame(50 - $result['cost'], service('credits')->balance($owner->id));
        $fresh = service('listings')->find($listing->id);
        $this->assertTrue($fresh->isFeatured());
        $this->assertEqualsWithDelta(time() + 7 * 86400, strtotime((string) $fresh->raw('featured_until')), 60);
        $this->assertSame(1, db_connect()->table('listing_promotions')->where(['listing_id' => $listing->id, 'status' => 'active'])->countAllResults());
    }

    public function testPromotionNeedsCreditsOwnershipAndAPublishedListing(): void
    {
        $owner   = $this->makeUser();
        $other   = $this->makeUser();
        $listing = $this->makeListing($owner);
        $paused  = $this->makeListing($owner, ['title' => 'Publicación pausada de prueba']);
        service('listings')->pause($paused, $owner->id);

        $this->assertFalse(service('promotions')->purchase($owner->id, $listing, 'featured', 7)['ok'], 'Sin créditos no hay promoción.');
        $this->assertSame(0, db_connect()->table('listing_promotions')->countAllResults());

        service('credits')->grant($other->id, 100, 'bonus', 'Bono');
        $this->assertFalse(service('promotions')->purchase($other->id, $listing, 'featured', 7)['ok'], 'No se promociona lo ajeno.');

        service('credits')->grant($owner->id, 100, 'bonus', 'Bono');
        $this->assertFalse(service('promotions')->purchase($owner->id, service('listings')->find($paused->id), 'featured', 7)['ok'], 'Solo publicaciones activas.');
        $this->assertFalse(service('promotions')->purchase($owner->id, $listing, 'inventada', 7)['ok']);
        $this->assertFalse(service('promotions')->purchase($owner->id, $listing, 'featured', 5)['ok'], 'Duración no permitida.');
    }

    public function testFeaturedLimitDependsOnThePlanAndExtendingDoesNotConsumeAnotherSlot(): void
    {
        $owner = $this->makeUser();   // gratis: 1 destacada simultánea
        $first = $this->makeListing($owner, ['title' => 'Primera publicación para destacar']);
        $second = $this->makeListing($owner, ['title' => 'Segunda publicación para destacar']);
        service('credits')->grant($owner->id, 500, 'bonus', 'Bono');

        $this->assertTrue(service('promotions')->purchase($owner->id, $first, 'featured', 3)['ok']);
        $blocked = service('promotions')->purchase($owner->id, $second, 'featured', 3);
        $this->assertFalse($blocked['ok']);
        $this->assertStringContainsString('destacad', mb_strtolower((string) $blocked['error']));

        // Extender la misma publicación sí se puede (no ocupa otro cupo).
        $before = strtotime((string) service('listings')->find($first->id)->raw('featured_until'));
        $this->assertTrue(service('promotions')->purchase($owner->id, service('listings')->find($first->id), 'featured', 7)['ok']);
        $this->assertGreaterThan($before + 6 * 86400, strtotime((string) service('listings')->find($first->id)->raw('featured_until')));

        $this->givePlan($owner, 'plus');
        $this->assertTrue(service('promotions')->purchase($owner->id, $second, 'featured', 3)['ok'], 'Con un plan superior hay más cupos.');
    }

    public function testExpiredPromotionsAreMarkedAsEnded(): void
    {
        $owner = $this->makeUser();
        service('credits')->grant($owner->id, 50, 'bonus', 'Bono');
        $listing = $this->makeListing($owner);
        service('promotions')->purchase($owner->id, $listing, 'featured', 3);
        db_connect()->table('listing_promotions')->update(['ends_at' => now_db(-60)]);

        $this->assertSame(1, service('promotions')->expireDue());
    }

    // ---------------------------------------------------------------- Pagos

    public function testFreeAndCustomPlansCannotBeCheckedOut(): void
    {
        $user = $this->makeUser();

        $this->assertFalse(service('payments')->startPlanCheckout($user, service('plans')->find('free'))['ok']);
        $this->assertFalse(service('payments')->startPlanCheckout($user, service('plans')->find('business_plus'))['ok']);
    }

    public function testApprovedPaymentActivatesThePlanExactlyOnce(): void
    {
        $user     = $this->makeUser();
        $checkout = service('payments')->startPlanCheckout($user, service('plans')->find('plus'));
        $payment  = $checkout['payment'];

        $this->assertTrue($checkout['ok']);
        $this->assertSame('pending', $payment->status);
        $this->assertSame('free', service('plans')->planFor($user->id)->code, 'Mientras el pago está pendiente no hay beneficios.');

        service('payments')->settle($payment->transaction_id, 'paid');
        service('payments')->settle($payment->transaction_id, 'paid');   // notificación duplicada
        service('payments')->settle($payment->transaction_id, 'failed'); // una notificación posterior no revierte un pago final

        service('plans')->flush();
        $this->assertSame('plus', service('plans')->planFor($user->id)->code);
        $this->assertSame(1, db_connect()->table('subscriptions')->where('user_id', $user->id)->countAllResults());
        $this->assertSame('paid', service('payments')->find($payment->transaction_id)->status);
        $this->assertSame(1, db_connect()->table('notifications')->where(['user_id' => $user->id, 'type' => 'payment'])->countAllResults());
    }

    public function testFailedAndCancelledPaymentsGrantNothing(): void
    {
        $user = $this->makeUser();
        $a    = service('payments')->startPlanCheckout($user, service('plans')->find('pro'))['payment'];
        $b    = service('payments')->startPlanCheckout($user, service('plans')->find('pro'))['payment'];

        service('payments')->settle($a->transaction_id, 'failed');
        service('payments')->settle($b->transaction_id, 'cancelled');

        $this->assertSame('free', service('plans')->planFor($user->id)->code);
        $this->assertSame(0, service('credits')->balance($user->id));
    }

    public function testNotifiedAmountMustMatchTheChargedAmount(): void
    {
        $user    = $this->makeUser();
        $payment = service('payments')->startPlanCheckout($user, service('plans')->find('pro'))['payment'];

        service('payments')->settle($payment->transaction_id, 'paid', null, ['notified_amount' => 1.0]);

        $this->assertSame('failed', service('payments')->find($payment->transaction_id)->status, 'Un pago por un monto distinto no activa el plan.');
        $this->assertSame('free', service('plans')->planFor($user->id)->code);
    }

    public function testCreditPackagePurchaseGrantsCreditsPlusBonusOnce(): void
    {
        $user    = $this->makeUser();
        $package = model(\App\Models\CreditPackageModel::class)->where('is_active', 1)->orderBy('position')->first();
        $checkout = service('payments')->startCreditsCheckout($user, $package);

        service('payments')->settle($checkout['payment']->transaction_id, 'paid');
        service('payments')->settle($checkout['payment']->transaction_id, 'paid');

        $this->assertSame((int) $package['credits'] + (int) $package['bonus_credits'], service('credits')->balance($user->id));
    }

    public function testInactivePackagesCannotBePurchased(): void
    {
        $user    = $this->makeUser();
        $package = model(\App\Models\CreditPackageModel::class)->first();
        $package['is_active'] = 0;

        $this->assertFalse(service('payments')->startCreditsCheckout($user, $package)['ok']);
    }

    public function testRefundMarksThePaymentAndTakesBackUnusedCredits(): void
    {
        $user     = $this->makeUser();
        $package  = model(\App\Models\CreditPackageModel::class)->where('is_active', 1)->orderBy('position')->first();
        $payment  = service('payments')->startCreditsCheckout($user, $package)['payment'];
        service('payments')->settle($payment->transaction_id, 'paid');
        $admin = $this->makeUser([], 'ADMIN');

        $this->assertTrue(service('payments')->refund(service('payments')->find($payment->transaction_id), $admin->id, 'Cliente lo solicitó'));
        $this->assertSame('refunded', service('payments')->find($payment->transaction_id)->status);
        $this->assertSame(0, service('credits')->balance($user->id));
        $this->assertFalse(service('payments')->refund(service('payments')->find($payment->transaction_id), $admin->id, 'otra vez'), 'No se reembolsa dos veces.');
    }

    public function testWebhookValidatesThePayloadAndTheSignature(): void
    {
        $user    = $this->makeUser();
        $payment = service('payments')->startPlanCheckout($user, service('plans')->find('plus'))['payment'];

        $this->assertFalse(service('payments')->handleNotification('mock', ['transaction_id' => $payment->transaction_id, 'status' => 'hackeado'])['ok']);
        $this->assertFalse(service('payments')->handleNotification('mock', ['status' => 'paid'])['ok']);
        $this->assertFalse(service('payments')->handleNotification('mock', ['transaction_id' => 'NO-EXISTE', 'status' => 'paid'])['ok']);
        $this->assertFalse(service('payments')->handleNotification('webpay', ['transaction_id' => $payment->transaction_id, 'status' => 'paid'])['ok'], 'Un proveedor sin adaptador implementado no acepta notificaciones.');

        $this->assertTrue(service('payments')->handleNotification('mock', ['transaction_id' => $payment->transaction_id, 'status' => 'paid', 'amount' => $payment->amount])['ok']);
    }

    public function testWebhookCannotSettleATransactionOfAnotherProvider(): void
    {
        $payment = service('payments')->startPlanCheckout($this->makeUser(), service('plans')->find('plus'))['payment'];
        db_connect()->table('payments')->where('id', $payment->id)->update(['provider' => 'webpay']);

        $result = service('payments')->handleNotification('mock', ['transaction_id' => $payment->transaction_id, 'status' => 'paid', 'amount' => $payment->amount]);

        $this->assertFalse($result['ok']);
        $this->assertSame('pending', service('payments')->find($payment->transaction_id)->status, 'No se acredita nada.');
    }

    public function testMockGatewayIsNeverAvailableInProduction(): void
    {
        $factory = new \App\Services\Payments\GatewayFactory(new \Config\Payments());

        $this->assertSame('mock', $factory->make('mock')->name(), 'En pruebas/desarrollo el sandbox funciona.');
        $this->expectException(GatewayNotConfiguredException::class);
        $factory->make('flow');
    }

    public function testPaymentReceiptEmailsCanBeRendered(): void
    {
        $user = $this->makeUser();
        MailService::$sent = [];

        service('mail')->send($user->email, 'payment_receipt', ['name' => 'Ana', 'concept' => 'Plan Plus (mensual)', 'amount' => '$4.990', 'transaction_id' => 'YB-TEST', 'date' => date('d/m/Y')]);

        $this->assertSame('payment_receipt', MailService::$sent[0]['template']);
    }
}
