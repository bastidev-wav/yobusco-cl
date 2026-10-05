<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Entities\Payment;
use App\Entities\Subscription;
use App\Entities\User;
use App\Models\PaymentModel;
use App\Models\SubscriptionModel;
use App\Services\PaymentService;
use App\Services\Payments\GatewayFactory;
use App\Services\Payments\MockPaymentGateway;
use App\Services\Payments\PaymentGatewayInterface;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\StreamFilterTrait;
use Tests\Support\AppTestCase;

/**
 * Renovación automática de planes: guardar la tarjeta (solo su token, cifrado), cobrar al vencer, reintentar los
 * rechazos, no cobrar dos veces y respetar cancelaciones, tarjetas quitadas y precios pactados.
 */
final class RecurringBillingTest extends AppTestCase
{
    use StreamFilterTrait;

    protected function tearDown(): void
    {
        Services::reset();
        parent::tearDown();
    }

    // ---------------------------------------------------------------- Ayudas

    /**
     * Contrata un plan con renovación automática pagando el primer período con la tarjeta de prueba indicada.
     *
     * @return array{0: User, 1: Subscription, 2: Payment}
     */
    private function subscribe(string $plan = 'plus', string $cycle = 'monthly', ?string $token = null, string $last4 = '4242'): array
    {
        $user     = $this->makeUser();
        $checkout = service('payments')->startPlanCheckout($user, service('plans')->find($plan), $cycle, true);
        $this->assertTrue($checkout['ok'], (string) ($checkout['error'] ?? ''));

        $payment = $checkout['payment'];
        service('payments')->settle($payment->transaction_id, 'paid', null, ['method' => ['token' => $token ?? MockPaymentGateway::tokenFor('ok'), 'brand' => 'Visa', 'last4' => $last4, 'exp_month' => 12, 'exp_year' => 2030]]);

        $sub = service('plans')->activeSubscription($user->id);
        $this->assertNotNull($sub);

        return [$user, $sub, model(PaymentModel::class)->find($payment->id)];
    }

    private function declineToken(): string
    {
        return MockPaymentGateway::tokenFor('decline');
    }

    /** Hace que el período de la suscripción haya terminado hace `$secondsAgo` segundos. */
    private function expirePeriod(Subscription|int $sub, int $secondsAgo = 60): Subscription
    {
        $id = $sub instanceof Subscription ? $sub->id : $sub;
        db_connect()->table('subscriptions')->where('id', $id)->update(['current_period_end' => now_db(-$secondsAgo), 'current_period_start' => now_db(-$secondsAgo - 30 * 86400)]);

        return model(SubscriptionModel::class)->find($id);
    }

    private function fresh(Subscription $sub): Subscription
    {
        return model(SubscriptionModel::class)->find($sub->id);
    }

    /** Permite que el próximo reintento programado se ejecute ahora. */
    private function skipWaiting(Subscription $sub): void
    {
        db_connect()->table('subscriptions')->where('id', $sub->id)->update(['next_renewal_attempt_at' => now_db(-5)]);
    }

    /** @return list<array<string, mixed>> cobros automáticos de la suscripción */
    private function charges(Subscription $sub): array
    {
        return db_connect()->table('payments')->like('transaction_id', "YBR-{$sub->id}-", 'after')->orderBy('id')->get()->getResultArray();
    }

    private function notified(User $user, string $title): int
    {
        return db_connect()->table('notifications')->where(['user_id' => $user->id, 'type' => 'renewal'])->like('title', $title)->countAllResults();
    }

    // ---------------------------------------------------------------- Guardar la tarjeta

    public function testPayingWithAutoRenewSavesTheCardAndTurnsItOn(): void
    {
        [$user, $sub, $payment] = $this->subscribe();

        $this->assertTrue($sub->auto_renew);
        $this->assertNotNull($sub->payment_method_id);
        $this->assertSame(4990, $sub->price_at_signup);

        $methods = service('paymentMethods')->forUser($user->id);
        $this->assertCount(1, $methods);
        $this->assertSame('4242', $methods[0]['last4']);
        $this->assertSame('Visa', $methods[0]['brand']);
        $this->assertArrayNotHasKey('token_encrypted', $methods[0], 'Las pantallas nunca reciben el token.');

        $this->assertSame($sub->payment_method_id, $payment->metadata['payment_method_id'] ?? null);
    }

    public function testTheTokenIsStoredEncryptedAndNeverInThePaymentRecord(): void
    {
        $token = 'mocktok_ok_secreto123456';
        [$user, $sub, $payment] = $this->subscribe(token: $token);

        $row = db_connect()->table('payment_methods')->where('user_id', $user->id)->get()->getRowArray();
        $this->assertStringNotContainsString('secreto123456', (string) $row['token_encrypted'], 'El token se guarda cifrado.');
        $this->assertSame($token, service('paymentMethods')->token((int) $row['id']), 'Pero se puede recuperar para cobrar.');

        $raw = (string) db_connect()->table('payments')->where('id', $payment->id)->get()->getRow()->metadata;
        $this->assertStringNotContainsString('secreto123456', $raw, 'El token tampoco queda en los metadatos del pago.');
        $this->assertStringNotContainsString('mocktok', $raw);
        $this->assertSame(64, strlen((string) $row['token_hash']));
    }

    public function testNormalCheckoutDoesNotTurnOnAutoRenew(): void
    {
        $user    = $this->makeUser();
        $payment = service('payments')->startPlanCheckout($user, service('plans')->find('plus'))['payment'];
        service('payments')->settle($payment->transaction_id, 'paid');

        $sub = service('plans')->activeSubscription($user->id);
        $this->assertFalse($sub->auto_renew);
        $this->assertNull($sub->payment_method_id);
        $this->assertSame([], service('paymentMethods')->forUser($user->id));

        $this->expirePeriod($sub);
        $this->assertSame(0, service('billing')->renewDue()['charged'], 'Sin renovación automática no se cobra nada.');
    }

    public function testAnApprovedCheckoutWithoutATokenKeepsTheSubscriptionButNotTheAutoRenewal(): void
    {
        $user    = $this->makeUser();
        $payment = service('payments')->startPlanCheckout($user, service('plans')->find('plus'), 'monthly', true)['payment'];
        service('payments')->settle($payment->transaction_id, 'paid');   // el proveedor no entregó medio de pago

        $sub = service('plans')->activeSubscription($user->id);
        $this->assertNotNull($sub, 'El plan se activa igual: ya está pagado.');
        $this->assertFalse($sub->auto_renew);
    }

    public function testAFailedCheckoutSavesNothing(): void
    {
        $user    = $this->makeUser();
        $payment = service('payments')->startPlanCheckout($user, service('plans')->find('plus'), 'monthly', true)['payment'];
        service('payments')->settle($payment->transaction_id, 'failed', null, ['method' => ['token' => MockPaymentGateway::tokenFor('ok'), 'last4' => '4242']]);

        $this->assertSame([], service('paymentMethods')->forUser($user->id), 'Un pago rechazado no guarda la tarjeta.');
        $this->assertNull(service('plans')->activeSubscription($user->id));
    }

    public function testTheSameCardIsNotSavedTwice(): void
    {
        [$user] = $this->subscribe(token: 'mocktok_ok_repetida');
        $first = service('paymentMethods')->forUser($user->id)[0]['id'];

        $this->assertSame((int) $first, service('paymentMethods')->store($user->id, 'mock', ['token' => 'mocktok_ok_repetida', 'last4' => '4242']));
        $this->assertCount(1, service('paymentMethods')->forUser($user->id));
    }

    public function testInvalidLast4AndLongBrandAreSanitised(): void
    {
        $user = $this->makeUser();
        $id   = service('paymentMethods')->store($user->id, 'mock', ['token' => 'mocktok_ok_x', 'brand' => str_repeat('V', 80), 'last4' => '4242 4242 4242 4242']);
        $row  = service('paymentMethods')->find($id, $user->id);

        $this->assertNull($row['last4'], 'Solo se aceptan 4 dígitos: nunca un número de tarjeta.');
        $this->assertSame(30, strlen((string) $row['brand']));
    }

    // ---------------------------------------------------------------- Cobro al vencer

    public function testTheRenewalChargesTheCardAndContinuesThePeriod(): void
    {
        [$user, $sub] = $this->subscribe();
        $balance      = service('credits')->balance($user->id);
        $oldEnd       = $this->expirePeriod($sub)->current_period_end->getTimestamp();

        $result = service('billing')->renewDue();

        $this->assertSame(1, $result['charged'], json_encode($result));
        $renewed = $this->fresh($sub);
        $this->assertSame('active', $renewed->status);
        $this->assertSame($oldEnd, $renewed->current_period_start->getTimestamp(), 'El nuevo período continúa donde terminó el anterior.');
        $this->assertSame($oldEnd + 30 * 86400, $renewed->current_period_end->getTimestamp());
        $this->assertSame(0, $renewed->renewal_attempts);
        $this->assertNull($renewed->next_renewal_attempt_at);
        $this->assertTrue($renewed->auto_renew);

        $charges = $this->charges($sub);
        $this->assertCount(1, $charges);
        $this->assertSame('paid', $charges[0]['status']);
        $this->assertSame(4990, (int) $charges[0]['amount']);
        $this->assertSame((int) $sub->id, (int) $charges[0]['subscription_id']);
        $this->assertStringStartsWith('YBR-' . $sub->id . '-' . date('Ymd', $oldEnd) . '-', $charges[0]['transaction_id']);

        $this->assertSame(1, db_connect()->table('subscriptions')->where('user_id', $user->id)->whereIn('status', ['active', 'past_due'])->countAllResults(), 'Se extiende la misma suscripción, no se crea otra.');

        $monthly = (int) (service('plans')->features($sub->plan_id)['monthly_credits'] ?? 0);
        $this->assertSame($balance + $monthly, service('credits')->balance($user->id), 'Se entregan los créditos del nuevo período.');
    }

    public function testTheSamePeriodIsNeverChargedTwice(): void
    {
        [, $sub] = $this->subscribe();
        $this->expirePeriod($sub);

        $this->assertSame(1, service('billing')->renewDue()['charged']);
        $this->assertSame(0, service('billing')->renewDue()['charged'], 'Una segunda pasada no vuelve a cobrar.');
        $this->assertCount(1, $this->charges($sub));
    }

    public function testNothingIsChargedBeforeThePeriodEnds(): void
    {
        [, $sub] = $this->subscribe();

        $this->assertSame(['charged' => 0, 'failed' => 0, 'errors' => 0, 'skipped' => 0], service('billing')->renewDue());
        $this->assertSame([], $this->charges($sub));
    }

    public function testTheAgreedPriceIsChargedEvenIfThePlanBecomesMoreExpensive(): void
    {
        [, $sub] = $this->subscribe();
        $this->expirePeriod($sub);

        db_connect()->table('plans')->where('id', $sub->plan_id)->update(['price_monthly' => 7990]);
        service('plans')->flush();

        service('billing')->renewDue();

        $this->assertSame(4990, (int) $this->charges($sub)[0]['amount'], 'Se cobra el precio con el que el cliente se suscribió.');
    }

    public function testYearlySubscriptionsRenewForAYear(): void
    {
        $plan = service('plans')->find('pro');
        $this->assertNotNull($plan->price_yearly, 'El plan PRO tiene precio anual.');

        [, $sub] = $this->subscribe('pro', 'yearly');
        $this->assertSame((int) $plan->price_yearly, $sub->price_at_signup);
        $oldEnd = $this->expirePeriod($sub)->current_period_end->getTimestamp();

        service('billing')->renewDue();

        $this->assertSame($oldEnd + 365 * 86400, $this->fresh($sub)->current_period_end->getTimestamp());
        $this->assertSame((int) $plan->price_yearly, (int) $this->charges($sub)[0]['amount']);
    }

    public function testALateChargeStartsTheNewPeriodTodayWithoutGaps(): void
    {
        [, $sub] = $this->subscribe();
        $this->expirePeriod($sub, 5 * 86400);   // el cobro se atrasó 5 días

        service('billing')->renewDue();
        $renewed = $this->fresh($sub);

        $this->assertEqualsWithDelta(time(), $renewed->current_period_start->getTimestamp(), 5);
        $this->assertGreaterThan(time() + 29 * 86400, $renewed->current_period_end->getTimestamp(), 'No se regalan días ni se cobra un período ya vencido.');
    }

    public function testEachRenewalGetsItsOwnTransactionIdAndTaxDocument(): void
    {
        [, $sub] = $this->subscribe();
        $this->expirePeriod($sub);
        service('billing')->renewDue();
        $this->expirePeriod($sub);
        service('billing')->renewDue();

        $charges = $this->charges($sub);
        $this->assertCount(2, $charges);
        $this->assertNotSame($charges[0]['transaction_id'], $charges[1]['transaction_id']);
        $this->assertSame(['paid', 'paid'], array_column($charges, 'status'));
    }

    // ---------------------------------------------------------------- Rechazos y reintentos

    public function testADeclinedChargeKeepsTheBenefitsAndRetriesAfterThreeAndSevenDays(): void
    {
        [$user, $sub] = $this->subscribe(token: $this->declineToken(), last4: '0341');
        $end          = $this->expirePeriod($sub)->current_period_end->getTimestamp();

        // 1.er intento (al vencer)
        $this->assertSame(1, service('billing')->renewDue()['failed']);
        $after = $this->fresh($sub);
        $this->assertSame('past_due', $after->status);
        $this->assertSame(1, $after->renewal_attempts);
        $this->assertEqualsWithDelta($end + 3 * 86400, $after->next_renewal_attempt_at->getTimestamp(), 2);
        $this->assertTrue($after->auto_renew);
        $this->assertSame('plus', service('plans')->planFor($user->id)->code, 'Mientras se reintenta conserva sus beneficios.');
        $this->assertSame(1, $this->notified($user, 'No pudimos cobrar tu renovación (intento 1 de 3)'));

        // Antes de la fecha del reintento no pasa nada.
        $this->assertSame(0, service('billing')->renewDue()['failed']);

        // 2.º intento (+3 días)
        $this->skipWaiting($sub);
        $this->assertSame(1, service('billing')->renewDue()['failed']);
        $after = $this->fresh($sub);
        $this->assertSame(2, $after->renewal_attempts);
        $this->assertEqualsWithDelta($end + 7 * 86400, $after->next_renewal_attempt_at->getTimestamp(), 2);
        $this->assertSame(1, $this->notified($user, 'intento 2 de 3'));

        // 3.er intento (+7 días): se agotaron.
        $this->skipWaiting($sub);
        $this->assertSame(1, service('billing')->renewDue()['failed']);
        $after = $this->fresh($sub);
        $this->assertFalse($after->auto_renew, 'Agotados los reintentos se apaga la renovación automática.');
        $this->assertNull($after->next_renewal_attempt_at);
        $this->assertSame(1, $this->notified($user, 'No pudimos renovar tu plan'));

        $charges = $this->charges($sub);
        $this->assertCount(3, $charges);
        $this->assertSame(['failed', 'failed', 'failed'], array_column($charges, 'status'));
        $this->assertSame('Fondos insuficientes (simulado)', $charges[0]['failure_reason']);

        // Y ya no se vuelve a intentar.
        $this->assertSame(['charged' => 0, 'failed' => 0, 'errors' => 0, 'skipped' => 0], service('billing')->renewDue());
    }

    public function testAfterTheLastFailureThePlanEventuallyExpires(): void
    {
        [$user, $sub] = $this->subscribe(token: $this->declineToken());
        $this->expirePeriod($sub, 8 * 86400);
        foreach ([1, 2, 3] as $_) {
            service('billing')->renewDue();
            $this->skipWaiting($sub);
        }
        $this->assertFalse($this->fresh($sub)->auto_renew);

        $this->assertNull(service('plans')->activeSubscription($user->id), 'Sin cobro y sin reintentos, el plan deja de estar vigente.');
        $this->assertSame(1, service('plans')->processRenewals()['expired']);
        $this->assertSame('expired', $this->fresh($sub)->status);
        $this->assertSame('free', service('plans')->planFor($user->id)->code);
    }

    public function testASubscriptionWithPendingRetriesIsNotExpiredByTheGraceCheck(): void
    {
        [, $sub] = $this->subscribe(token: $this->declineToken());
        $this->expirePeriod($sub, 6 * 86400);   // más que los 5 días de gracia
        db_connect()->table('subscriptions')->where('id', $sub->id)->update(['status' => 'past_due', 'renewal_attempts' => 1, 'next_renewal_attempt_at' => now_db(86400)]);

        $this->assertSame(0, service('plans')->processRenewals()['expired'], 'Primero se agotan los reintentos.');
        $this->assertSame('past_due', $this->fresh($sub)->status);

        // Sin renovación automática, el mismo caso sí vence.
        db_connect()->table('subscriptions')->where('id', $sub->id)->update(['auto_renew' => 0, 'next_renewal_attempt_at' => null]);
        $this->assertSame(1, service('plans')->processRenewals()['expired']);
    }

    public function testASuccessfulRetryRestoresEverything(): void
    {
        [$user, $sub] = $this->subscribe(token: $this->declineToken());
        $this->expirePeriod($sub);
        service('billing')->renewDue();
        $this->assertSame('past_due', $this->fresh($sub)->status);

        // El cliente registra una tarjeta que sí funciona.
        $card = service('paymentMethods')->store($user->id, 'mock', ['token' => MockPaymentGateway::tokenFor('ok'), 'brand' => 'Mastercard', 'last4' => '5555']);
        service('plans')->enableAutoRenew($sub->id, $card);
        $this->assertSame(1, service('billing')->renewDue()['charged']);

        $after = $this->fresh($sub);
        $this->assertSame('active', $after->status);
        $this->assertSame(0, $after->renewal_attempts);
        $this->assertSame($card, $after->payment_method_id);
        $this->assertCount(2, $this->charges($sub));
    }

    public function testRegisteringANewCardChargesAPendingRenewalRightAway(): void
    {
        [$user, $sub] = $this->subscribe(token: $this->declineToken());
        $this->expirePeriod($sub);
        service('billing')->renewDue();
        $this->assertSame('past_due', $this->fresh($sub)->status);

        $update = service('payments')->startCardUpdate($user, $this->fresh($sub));
        $this->assertTrue($update['ok'], (string) ($update['error'] ?? ''));
        $this->assertSame('other', $update['payment']->purpose);
        $this->assertSame(0.0, (float) $update['payment']->amount, 'Registrar la tarjeta no cobra nada.');

        service('payments')->settle($update['payment']->transaction_id, 'paid', null, ['method' => ['token' => MockPaymentGateway::tokenFor('ok'), 'brand' => 'Visa', 'last4' => '4242']]);

        $after = $this->fresh($sub);
        $this->assertSame('active', $after->status, 'El cobro pendiente se hizo al tiro con la tarjeta nueva.');
        $this->assertTrue($after->auto_renew);
        $this->assertGreaterThan(time(), $after->current_period_end->getTimestamp());
        $charges = $this->charges($sub);
        $this->assertSame('paid', end($charges)['status'] ?? null);
        $this->assertSame(0, db_connect()->table('notifications')->where(['user_id' => $user->id, 'type' => 'payment'])->like('body', '$0')->countAllResults(), 'Registrar una tarjeta no es un pago.');
    }

    public function testCardUpdateBeforeTheDueDateJustSwapsTheCard(): void
    {
        [$user, $sub, ] = $this->subscribe();
        $oldCard        = $sub->payment_method_id;

        $update = service('payments')->startCardUpdate($user, $sub);
        service('payments')->settle($update['payment']->transaction_id, 'paid', null, ['method' => ['token' => MockPaymentGateway::tokenFor('ok'), 'brand' => 'Mastercard', 'last4' => '5555']]);

        $after = $this->fresh($sub);
        $this->assertNotSame($oldCard, $after->payment_method_id);
        $this->assertSame([], $this->charges($sub), 'Todavía no vence: no se cobra.');
        $this->assertSame($sub->current_period_end->getTimestamp(), $after->current_period_end->getTimestamp());
    }

    public function testCardUpdateIsOnlyForTheOwnerOfAnActiveSubscription(): void
    {
        [, $sub] = $this->subscribe();
        $this->assertFalse(service('payments')->startCardUpdate($this->makeUser(), $sub)['ok'], 'Nadie cambia la tarjeta de otro.');

        db_connect()->table('subscriptions')->where('id', $sub->id)->update(['status' => 'cancelled']);
        $this->assertFalse(service('payments')->startCardUpdate(service('users')->find($sub->user_id), $this->fresh($sub))['ok']);
    }

    // ---------------------------------------------------------------- Caída del proveedor

    public function testAnOutageDoesNotCountAsADeclinedAttempt(): void
    {
        [$user, $sub] = $this->subscribe(token: 'mocktok_outage_abc');
        $this->expirePeriod($sub);

        $result = service('billing')->renewDue();
        $this->assertSame(1, $result['errors'], json_encode($result));

        $after = $this->fresh($sub);
        $this->assertSame(0, $after->renewal_attempts, 'Una caída del proveedor no gasta un intento.');
        $this->assertSame('past_due', $after->status);
        $this->assertEqualsWithDelta(time() + 3600, $after->next_renewal_attempt_at->getTimestamp(), 5, 'Se reintenta en una hora.');
        $this->assertTrue($after->auto_renew);
        $this->assertSame('plus', service('plans')->planFor($user->id)->code);
        $this->assertSame(0, $this->notified($user, 'No pudimos cobrar'), 'No se alarma al cliente por algo que no es culpa suya.');

        // El cobro NO se da por fallido: pudo haberse hecho (tiempo agotado después de aprobar). Queda pendiente.
        $charges = $this->charges($sub);
        $this->assertCount(1, $charges);
        $this->assertSame('pending', $charges[0]['status']);

        // Mientras siga pendiente y reciente no se inicia otro cobro.
        $this->skipWaiting($sub);
        $this->assertSame(0, service('billing')->renewDue()['charged']);
        $this->assertCount(1, $this->charges($sub));

        // Una hora después se concilia con el proveedor (el sandbox no recuerda cobros: queda como no cobrado).
        db_connect()->table('payments')->where('id', $charges[0]['id'])->update(['created_at' => now_db(-3600)]);
        $this->assertSame(1, service('billing')->renewDue()['failed']);
        $this->assertSame('failed', $this->charges($sub)[0]['status']);

        // Cuando el cliente cambia a una tarjeta que funciona, el cobro se completa con un id distinto.
        $card = service('paymentMethods')->store($user->id, 'mock', ['token' => MockPaymentGateway::tokenFor('ok'), 'last4' => '4242']);
        service('plans')->enableAutoRenew($sub->id, $card);
        $this->assertSame(1, service('billing')->renewDue()['charged']);

        $charges = $this->charges($sub);
        $this->assertCount(2, $charges);
        $this->assertNotSame($charges[0]['transaction_id'], $charges[1]['transaction_id']);
    }

    public function testATimedOutChargeThatActuallyWentThroughIsReconciledAndNeverChargedTwice(): void
    {
        // Proveedor que cobra pero no alcanza a responder (tiempo agotado) y que luego confirma el cobro al consultarlo.
        $provider = new class implements \App\Services\Payments\RecurringGatewayInterface {
            public int $charges = 0;

            public function name(): string
            {
                return 'mock';
            }

            public function createCheckout(Payment $payment, array $context): array
            {
                return ['redirect_url' => 'https://x.example/', 'provider_reference' => 'R'];
            }

            public function parseNotification(array $payload, array $headers = []): array
            {
                return [];
            }

            public function supportsRecurring(): bool
            {
                return true;
            }

            public function chargeStoredMethod(string $methodToken, Payment $payment, array $context = []): array
            {
                $this->charges++;

                throw new \RuntimeException('cURL error 28: Operation timed out');
            }

            public function lookupCharge(string $transactionId): array
            {
                return ['status' => 'paid', 'provider_reference' => 'AUTH-77', 'failure_reason' => null];
            }

            public function removeStoredMethod(string $methodToken, int $userId): void
            {
            }
        };

        [, $sub] = $this->subscribe();
        $this->expirePeriod($sub);

        $factory = new class ($provider) extends GatewayFactory {
            public function __construct(private readonly \App\Services\Payments\PaymentGatewayInterface $gateway)
            {
            }

            public function make(?string $driver = null): \App\Services\Payments\PaymentGatewayInterface
            {
                return $this->gateway;
            }

            public function available(): array
            {
                return ['mock'];
            }
        };
        Services::injectMock('payments', new PaymentService($factory));

        $this->assertSame(1, service('billing')->renewDue()['errors']);
        $this->assertSame(1, $provider->charges);

        // Una hora después, el ciclo siguiente concilia: el proveedor sí cobró.
        db_connect()->table('payments')->where('transaction_id', $this->charges($sub)[0]['transaction_id'])->update(['created_at' => now_db(-3600)]);
        $this->skipWaiting($sub);
        $this->assertSame(1, service('billing')->renewDue()['charged']);

        $this->assertSame(1, $provider->charges, 'No se volvió a cobrar: se confirmó el cobro que ya existía.');
        $charges = $this->charges($sub);
        $this->assertCount(1, $charges);
        $this->assertSame('paid', $charges[0]['status']);
        $this->assertSame('active', $this->fresh($sub)->status);
        $this->assertGreaterThan(time(), $this->fresh($sub)->current_period_end->getTimestamp());
    }

    public function testAChargeThePaymentProviderStillHasPendingIsNotMarkedAsFailed(): void
    {
        $provider = new class implements \App\Services\Payments\RecurringGatewayInterface {
            public function name(): string
            {
                return 'mock';
            }

            public function createCheckout(Payment $payment, array $context): array
            {
                return ['redirect_url' => 'https://x.example/', 'provider_reference' => 'R'];
            }

            public function parseNotification(array $payload, array $headers = []): array
            {
                return [];
            }

            public function supportsRecurring(): bool
            {
                return true;
            }

            public function chargeStoredMethod(string $methodToken, Payment $payment, array $context = []): array
            {
                return ['status' => 'pending', 'provider_reference' => null, 'failure_reason' => null];
            }

            public function lookupCharge(string $transactionId): array
            {
                return ['status' => 'pending', 'provider_reference' => null, 'failure_reason' => null];
            }

            public function removeStoredMethod(string $methodToken, int $userId): void
            {
            }
        };

        [$user, $sub] = $this->subscribe();
        $this->expirePeriod($sub);

        $factory = new class ($provider) extends GatewayFactory {
            public function __construct(private readonly \App\Services\Payments\PaymentGatewayInterface $gateway)
            {
            }

            public function make(?string $driver = null): \App\Services\Payments\PaymentGatewayInterface
            {
                return $this->gateway;
            }

            public function available(): array
            {
                return ['mock'];
            }
        };
        Services::injectMock('payments', new PaymentService($factory));

        $this->assertSame(1, service('billing')->renewDue()['skipped']);
        $after = $this->fresh($sub);
        $this->assertSame('past_due', $after->status);
        $this->assertSame(0, $after->renewal_attempts, 'Un cobro por confirmar no gasta un intento.');
        $this->assertSame('pending', $this->charges($sub)[0]['status']);
        $this->assertSame(0, $this->notified($user, 'No pudimos cobrar'));
        $this->assertSame('plus', service('plans')->planFor($user->id)->code, 'Mientras tanto conserva sus beneficios.');

        // Si pasan dos días y el proveedor sigue sin confirmar, se da por no cobrado y se programa el reintento.
        db_connect()->table('payments')->where('transaction_id', $this->charges($sub)[0]['transaction_id'])->update(['created_at' => now_db(-3 * 86400)]);
        $this->skipWaiting($sub);
        $this->assertSame(1, service('billing')->renewDue()['failed']);
        $this->assertSame('failed', $this->charges($sub)[0]['status']);
        $this->assertSame(1, $this->fresh($sub)->renewal_attempts);
    }

    public function testAChargeLeftPendingByACrashedProcessIsReconciledWithTheProvider(): void
    {
        [$user, $sub] = $this->subscribe();
        $end          = $this->expirePeriod($sub)->current_period_end->getTimestamp();

        $tx = 'YBR-' . $sub->id . '-' . date('Ymd', $end) . '-1';
        model(PaymentModel::class)->insert([
            'transaction_id' => $tx, 'user_id' => $user->id, 'purpose' => 'subscription', 'plan_id' => $sub->plan_id, 'subscription_id' => $sub->id, 'provider' => 'mock',
            'amount' => 4990, 'currency' => 'CLP', 'status' => 'pending', 'metadata' => ['renewal_of' => $sub->id, 'attempt' => 1], 'created_at' => now_db(-1200), 'updated_at' => now_db(-1200),
        ]);

        // Un cobro pendiente RECIENTE se respeta: otro proceso lo está resolviendo.
        db_connect()->table('payments')->where('transaction_id', $tx)->update(['created_at' => now_db(-30)]);
        $this->assertSame(['charged' => 0, 'failed' => 0, 'errors' => 0, 'skipped' => 1], service('billing')->renewDue());
        $this->assertCount(1, $this->charges($sub), 'No se inicia un segundo cobro mientras el primero sigue pendiente.');

        // Uno antiguo se concilia (el sandbox no recuerda cobros: queda como no cobrado y se programa el reintento).
        db_connect()->table('payments')->where('transaction_id', $tx)->update(['created_at' => now_db(-1200)]);
        $this->assertSame(1, service('billing')->renewDue()['failed']);
        $this->assertSame('failed', $this->charges($sub)[0]['status']);
        $this->assertSame(1, $this->fresh($sub)->renewal_attempts);
    }

    // ---------------------------------------------------------------- Cancelar, desactivar y quitar tarjeta

    public function testCancellingTheRenewalStopsTheCharges(): void
    {
        [$user, $sub] = $this->subscribe();
        $this->assertTrue(service('plans')->cancel($user->id, true));
        $this->assertFalse($this->fresh($sub)->auto_renew, 'Cancelar apaga el cobro automático.');

        $this->expirePeriod($sub);
        $this->assertSame(0, service('billing')->renewDue()['charged']);
        $this->assertSame([], $this->charges($sub));
    }

    public function testASubscriptionMarkedToCancelIsNeverChargedEvenIfAutoRenewIsStillOn(): void
    {
        [, $sub] = $this->subscribe();
        db_connect()->table('subscriptions')->where('id', $sub->id)->update(['cancel_at_period_end' => 1]);
        $this->expirePeriod($sub);

        $this->assertSame(0, service('billing')->renewDue()['charged'], 'Defensa en profundidad: la consulta excluye las canceladas.');
    }

    public function testTheCustomerCanTurnOffAutoRenewalAndKeepTheirBenefitsUntilTheEnd(): void
    {
        [$user, $sub] = $this->subscribe();

        $this->assertTrue(service('plans')->disableAutoRenew($user->id));
        $this->assertFalse(service('plans')->disableAutoRenew($user->id), 'Ya estaba desactivada.');

        $after = $this->fresh($sub);
        $this->assertFalse($after->auto_renew);
        $this->assertSame('plus', service('plans')->planFor($user->id)->code);
        $this->assertCount(1, service('paymentMethods')->forUser($user->id), 'La tarjeta sigue guardada hasta que el cliente la quite.');

        $this->expirePeriod($sub);
        $this->assertSame(0, service('billing')->renewDue()['charged']);
    }

    public function testRemovingTheCardTurnsOffTheRenewalForEveryPlanUsingIt(): void
    {
        [$user, $sub] = $this->subscribe();
        $card         = (int) $sub->payment_method_id;

        $this->assertFalse(service('paymentMethods')->remove($this->makeUser()->id, $card), 'Solo el dueño puede quitar su tarjeta.');
        $this->assertTrue(service('paymentMethods')->remove($user->id, $card));

        $after = $this->fresh($sub);
        $this->assertFalse($after->auto_renew);
        $this->assertNull($after->payment_method_id);
        $this->assertSame([], service('paymentMethods')->forUser($user->id), 'La lista oculta las tarjetas quitadas.');
        $this->assertSame(0, db_connect()->table('payment_methods')->where(['user_id' => $user->id, 'deleted_at' => null])->countAllResults());

        $this->expirePeriod($sub);
        $this->assertSame(0, service('billing')->renewDue()['charged']);
    }

    public function testARemovedCardCanBeAddedAgain(): void
    {
        [$user, $sub] = $this->subscribe(token: 'mocktok_ok_vuelve');
        service('paymentMethods')->remove($user->id, (int) $sub->payment_method_id);

        $id = service('paymentMethods')->store($user->id, 'mock', ['token' => 'mocktok_ok_vuelve', 'last4' => '4242']);

        $this->assertSame((int) $sub->payment_method_id, $id, 'Se reutiliza el registro en vez de duplicarlo.');
        $this->assertCount(1, service('paymentMethods')->forUser($user->id));
    }

    public function testAMethodThatDoesNotBelongToTheCustomerIsNeverCharged(): void
    {
        [, $sub]   = $this->subscribe();
        $stranger  = $this->makeUser();
        $strangers = service('paymentMethods')->store($stranger->id, 'mock', ['token' => MockPaymentGateway::tokenFor('ok'), 'last4' => '1111']);
        db_connect()->table('subscriptions')->where('id', $sub->id)->update(['payment_method_id' => $strangers]);
        $this->expirePeriod($sub);

        $result = service('billing')->renewDue();

        $this->assertSame(0, $result['charged']);
        $this->assertSame([], $this->charges($sub));
        $this->assertFalse($this->fresh($sub)->auto_renew, 'Se desactiva y se avisa en vez de cobrar una tarjeta ajena.');
    }

    // ---------------------------------------------------------------- Pasarela sin cobro recurrente

    public function testAGatewayWithoutRecurringSupportRejectsAutoRenewal(): void
    {
        $plain = new class implements PaymentGatewayInterface {
            public function name(): string
            {
                return 'plain';
            }

            public function createCheckout(Payment $payment, array $context): array
            {
                return ['redirect_url' => 'https://pagos.example/' . $payment->transaction_id, 'provider_reference' => 'P-1'];
            }

            public function parseNotification(array $payload, array $headers = []): array
            {
                return [];
            }

            public function supportsRecurring(): bool
            {
                return false;
            }
        };
        $factory = new class ($plain) extends GatewayFactory {
            public function __construct(private readonly PaymentGatewayInterface $gateway)
            {
            }

            public function make(?string $driver = null): PaymentGatewayInterface
            {
                return $this->gateway;
            }

            public function isAvailable(): bool
            {
                return true;
            }
        };
        Services::injectMock('payments', new PaymentService($factory));

        $user = $this->makeUser();
        $this->assertFalse(service('payments')->isRecurringAvailable());

        $recurring = service('payments')->startPlanCheckout($user, service('plans')->find('plus'), 'monthly', true);
        $this->assertFalse($recurring['ok']);
        $this->assertStringContainsString('renovación automática', $recurring['error']);

        $this->assertTrue(service('payments')->startPlanCheckout($user, service('plans')->find('plus'))['ok'], 'La compra normal sigue funcionando.');
    }

    // ---------------------------------------------------------------- Avisos

    public function testTheReminderTellsWhichCardWillBeChargedAndHowMuch(): void
    {
        [$user, $sub] = $this->subscribe();
        db_connect()->table('subscriptions')->where('id', $sub->id)->update(['current_period_end' => now_db(2 * 86400)]);

        service('plans')->processRenewals();

        $note = db_connect()->table('notifications')->where(['user_id' => $user->id, 'type' => 'renewal'])->get()->getRowArray();
        $this->assertNotNull($note);
        $this->assertSame('Renovaremos tu plan automáticamente', $note['title']);
        $this->assertStringContainsString('••••4242', $note['body']);
        $this->assertStringContainsString('4.990', $note['body']);
    }

    public function testTheMaintenanceCommandChargesDueRenewals(): void
    {
        [, $sub] = $this->subscribe();
        $this->expirePeriod($sub);

        $original = $_SERVER['argv'] ?? [];
        $_SERVER['argv'] = ['spark', 'app:maintenance', '--only', 'renewals'];
        $_SERVER['argc'] = count($_SERVER['argv']);
        CLI::init();   // CLI::getOption() lee las opciones de argv
        $this->resetStreamFilterBuffer();

        try {
            command('app:maintenance --only renewals');
            $output = $this->getStreamFilterBuffer();
        } finally {
            $_SERVER['argv'] = $original;
            $_SERVER['argc'] = count($original);
            CLI::init();
        }

        $this->assertStringContainsString('1 cobradas', $output);
        $this->assertSame('paid', $this->charges($sub)[0]['status']);
    }
}
