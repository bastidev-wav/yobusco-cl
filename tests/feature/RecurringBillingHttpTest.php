<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\Subscription;
use App\Entities\User;
use App\Models\SubscriptionModel;
use App\Services\Payments\MockPaymentGateway;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Tests\Support\AppTestCase;

/**
 * Renovación automática por HTTP: casilla en /planes, tarjetas del sandbox, panel de /cuenta/plan y sus acciones.
 */
final class RecurringBillingHttpTest extends AppTestCase
{
    use FeatureTestTrait;

    private const CSRF = 'c1d2e3f4a5b60718293a4b5c6d7e8f90';

    protected function tearDown(): void
    {
        Services::reset();
        parent::tearDown();
    }

    private function session(?User $user = null): void
    {
        $this->withSession(($user === null ? [] : ['user_id' => $user->id, 'auth_at' => time() + 1]) + ['csrf_test_name' => self::CSRF]);
        Services::resetSingle('auth');
        Services::resetSingle('security');
    }

    private function httpStatus(string $method, string $uri, array $params = []): int
    {
        try {
            return (int) $this->call($method, $uri, $params)->response()->getStatusCode();
        } catch (PageNotFoundException) {
            return 404;
        } catch (SecurityException) {
            return 403;
        }
    }

    private function raw(TestResponse $response): string
    {
        return html_entity_decode((string) $response->response()->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function submit(string $uri, array $params = []): TestResponse
    {
        return $this->call('post', $uri, $params + ['csrf_test_name' => self::CSRF]);
    }

    private function page(string $uri, User $user): string
    {
        $this->session($user);

        return $this->raw($this->get($uri));
    }

    /** Suscripción con renovación automática ya activa. */
    private function subscribed(string $token = 'ok'): array
    {
        $user    = $this->makeUser();
        $payment = service('payments')->startPlanCheckout($user, service('plans')->find('plus'), 'monthly', true)['payment'];
        service('payments')->settle($payment->transaction_id, 'paid', null, ['method' => ['token' => MockPaymentGateway::tokenFor($token), 'brand' => 'Visa', 'last4' => $token === 'ok' ? '4242' : '0341', 'exp_month' => 7, 'exp_year' => 2031]]);

        return [$user, service('plans')->activeSubscription($user->id)];
    }

    private function fresh(Subscription $sub): Subscription
    {
        return model(SubscriptionModel::class)->find($sub->id);
    }

    // ---------------------------------------------------------------- /planes y el sandbox

    public function testThePlansPageOffersAutoRenewalWhenTheGatewaySupportsIt(): void
    {
        $this->session();
        $html = $this->raw($this->get('/planes'));

        $this->assertStringContainsString('name="auto_renew"', $html);
        $this->assertStringContainsString('Renovar automáticamente', $html);
        $this->assertStringNotContainsString('name="auto_renew" value="1" class="mt-0.5 size-4 accent-brand" checked', $html, 'Nunca viene marcada de antemano.');
    }

    public function testSubscribingWithAutoRenewShowsTheTestCardsAndSavesTheChosenOne(): void
    {
        $user = $this->makeUser();
        $this->session($user);

        $response = $this->submit('/planes/plus/suscribir', ['cycle' => 'monthly', 'auto_renew' => '1']);
        $this->assertTrue($response->isRedirect());
        $path = parse_url((string) $response->getRedirectUrl(), PHP_URL_PATH);
        $this->assertStringContainsString('/pagos/sandbox/', (string) $path);

        $this->session($user);
        $html = $this->raw($this->get(substr((string) $path, strpos((string) $path, '/pagos'))));
        $this->assertStringContainsString('Tarjeta para la renovación automática', $html);
        $this->assertStringContainsString('name="card" value="decline"', $html);

        $tx = basename((string) $path);
        $this->session($user);
        $this->submit('/pagos/sandbox/' . $tx, ['outcome' => 'approve', 'card' => 'decline']);

        $sub = service('plans')->activeSubscription($user->id);
        $this->assertNotNull($sub);
        $this->assertTrue($sub->auto_renew);
        $this->assertSame('0341', service('paymentMethods')->forUser($user->id)[0]['last4']);
    }

    public function testSubscribingWithoutTheCheckboxDoesNotAskForACard(): void
    {
        $user = $this->makeUser();
        $this->session($user);
        $response = $this->submit('/planes/plus/suscribir', ['cycle' => 'monthly']);
        $tx       = basename((string) parse_url((string) $response->getRedirectUrl(), PHP_URL_PATH));

        $this->session($user);
        $this->assertStringNotContainsString('Tarjeta para la renovación automática', $this->raw($this->get('/pagos/sandbox/' . $tx)));

        $this->session($user);
        $this->submit('/pagos/sandbox/' . $tx, ['outcome' => 'approve']);
        $this->assertFalse(service('plans')->activeSubscription($user->id)->auto_renew);
    }

    public function testAnUnknownCardInTheSandboxFallsBackToTheApprovingOne(): void
    {
        $user    = $this->makeUser();
        $payment = service('payments')->startPlanCheckout($user, service('plans')->find('plus'), 'monthly', true)['payment'];

        $this->session($user);
        $this->submit('/pagos/sandbox/' . $payment->transaction_id, ['outcome' => 'approve', 'card' => '../../etc/passwd']);

        $this->assertSame('4242', service('paymentMethods')->forUser($user->id)[0]['last4']);
    }

    public function testRejectingInTheSandboxSavesNoCard(): void
    {
        $user    = $this->makeUser();
        $payment = service('payments')->startPlanCheckout($user, service('plans')->find('plus'), 'monthly', true)['payment'];

        $this->session($user);
        $this->submit('/pagos/sandbox/' . $payment->transaction_id, ['outcome' => 'reject', 'card' => 'ok']);

        $this->assertSame([], service('paymentMethods')->forUser($user->id));
    }

    // ---------------------------------------------------------------- /cuenta/plan

    public function testThePlanPageShowsTheCardAndTheNextCharge(): void
    {
        [$user, $sub] = $this->subscribed();
        $html         = $this->page('/cuenta/plan', $user);

        $this->assertStringContainsString('Renovación automática', $html);
        $this->assertStringContainsString('Visa ••••4242', $html);
        $this->assertStringContainsString('Próximo cobro', $html);
        $this->assertStringContainsString('cuenta/plan/renovacion/desactivar', $html);
        $this->assertStringContainsString('Cambiar tarjeta', $html);
        $this->assertStringNotContainsString('mocktok', $html, 'El token nunca llega a la pantalla.');
        $this->assertStringNotContainsString('Reintentar el cobro ahora', $html, 'Solo se ofrece cuando hay un cobro pendiente.');
    }

    public function testThePlanPageOffersToTurnItOnWhenItIsOff(): void
    {
        $user    = $this->makeUser();
        $payment = service('payments')->startPlanCheckout($user, service('plans')->find('plus'))['payment'];
        service('payments')->settle($payment->transaction_id, 'paid');

        $html = $this->page('/cuenta/plan', $user);
        $this->assertStringContainsString('Registrar tarjeta y activar', $html);
        $this->assertStringNotContainsString('Tarjetas guardadas', $html);
    }

    public function testThePlanPageWarnsAboutAPendingChargeAndOffersToRetry(): void
    {
        [$user, $sub] = $this->subscribed('decline');
        db_connect()->table('subscriptions')->where('id', $sub->id)->update(['current_period_end' => now_db(-60)]);
        service('billing')->renewDue();

        $html = $this->page('/cuenta/plan', $user);
        $this->assertStringContainsString('No pudimos cobrar tu renovación', $html);
        $this->assertStringContainsString('Reintentar el cobro ahora', $html);
        $this->assertStringContainsString('Pago pendiente', $html);
    }

    public function testRegisteringCardsDoesNotShowUpInThePaymentHistory(): void
    {
        [$user, $sub] = $this->subscribed();
        $update = service('payments')->startCardUpdate($user, $sub)['payment'];
        service('payments')->settle($update->transaction_id, 'paid', null, ['method' => ['token' => MockPaymentGateway::tokenFor('ok'), 'last4' => '1111', 'brand' => 'Visa']]);

        $html = $this->page('/cuenta/plan', $user);
        $this->assertSame(1, substr_count($html, 'Suscripción</td>'), 'Solo aparece el pago real del plan.');
        $this->assertStringNotContainsString('Método de pago para la renovación automática', $html);
    }

    public function testTheCustomerCanTurnOffAutoRenewal(): void
    {
        [$user, $sub] = $this->subscribed();

        $this->session($user);
        $this->assertTrue($this->submit('/cuenta/plan/renovacion/desactivar')->isRedirect());

        $this->assertFalse($this->fresh($sub)->auto_renew);
        $this->assertSame('plus', service('plans')->planFor($user->id)->code);
    }

    public function testCancellingTheRenewalAlsoStopsTheAutomaticCharge(): void
    {
        [$user, $sub] = $this->subscribed();

        $this->session($user);
        $this->submit('/cuenta/plan/cancelar');

        $after = $this->fresh($sub);
        $this->assertTrue($after->cancel_at_period_end);
        $this->assertFalse($after->auto_renew);

        $html = $this->page('/cuenta/plan', $user);
        $this->assertStringContainsString('Cancelaste la renovación', $html);
        $this->assertStringContainsString('Registrar tarjeta y activar', $html, 'Puede arrepentirse y reactivarla.');
    }

    public function testTheCustomerCanRemoveACardAndOnlyTheirOwn(): void
    {
        [$user, $sub] = $this->subscribed();
        [$other]      = $this->subscribed();
        $mine         = (int) $sub->payment_method_id;
        $theirs       = (int) service('paymentMethods')->forUser($other->id)[0]['id'];

        $this->session($user);
        $this->submit('/cuenta/plan/tarjeta/' . $theirs . '/eliminar');
        $this->assertCount(1, service('paymentMethods')->forUser($other->id), 'No se puede quitar la tarjeta de otra persona.');

        $this->session($user);
        $this->submit('/cuenta/plan/tarjeta/' . $mine . '/eliminar');

        $this->assertSame([], service('paymentMethods')->forUser($user->id));
        $this->assertFalse($this->fresh($sub)->auto_renew);
    }

    public function testRetryNowChargesThePendingRenewal(): void
    {
        [$user, $sub] = $this->subscribed('decline');
        db_connect()->table('subscriptions')->where('id', $sub->id)->update(['current_period_end' => now_db(-60)]);
        service('billing')->renewDue();

        // Mientras la tarjeta siga rechazando, el reintento manual también falla.
        $this->session($user);
        $this->submit('/cuenta/plan/renovacion/reintentar');
        $this->assertSame('past_due', $this->fresh($sub)->status);

        // Con una tarjeta nueva que funciona, se cobra al tiro.
        $card = service('paymentMethods')->store($user->id, 'mock', ['token' => MockPaymentGateway::tokenFor('ok'), 'last4' => '4242', 'brand' => 'Visa']);
        db_connect()->table('subscriptions')->where('id', $sub->id)->update(['payment_method_id' => $card]);
        $this->session($user);
        $this->submit('/cuenta/plan/renovacion/reintentar');

        $after = $this->fresh($sub);
        $this->assertSame('active', $after->status);
        $this->assertGreaterThan(time(), $after->current_period_end->getTimestamp());
    }

    public function testRetryNowIsRefusedWhenThereIsNothingPending(): void
    {
        [$user, $sub] = $this->subscribed();

        $this->session($user);
        $this->submit('/cuenta/plan/renovacion/reintentar');

        $this->assertSame([], db_connect()->table('payments')->like('transaction_id', 'YBR-', 'after')->get()->getResultArray(), 'Un plan al día no se cobra por adelantado.');
        $this->assertSame($sub->current_period_end->getTimestamp(), $this->fresh($sub)->current_period_end->getTimestamp());
    }

    public function testTheCardUpdateActionRedirectsToTheProvider(): void
    {
        [$user, $sub] = $this->subscribed();

        $this->session($user);
        $response = $this->submit('/cuenta/plan/renovacion/tarjeta');

        $this->assertTrue($response->isRedirect());
        $this->assertStringContainsString('/pagos/sandbox/', (string) $response->getRedirectUrl());
    }

    public function testEveryRenewalActionNeedsLoginAndCsrf(): void
    {
        foreach (['/cuenta/plan/renovacion/desactivar', '/cuenta/plan/renovacion/tarjeta', '/cuenta/plan/renovacion/reintentar', '/cuenta/plan/tarjeta/1/eliminar'] as $uri) {
            $this->session();
            $response = $this->submit($uri);
            $this->assertTrue($response->isRedirect(), $uri);
            $this->assertStringContainsString('ingresar', (string) $response->getRedirectUrl(), $uri);

            [$user] = $this->subscribed();
            $this->session($user);
            $this->assertSame(403, $this->httpStatus('post', $uri), "{$uri} sin token CSRF");
        }
    }
}
