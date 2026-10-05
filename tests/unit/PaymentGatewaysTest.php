<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Entities\Payment;
use App\Entities\User;
use App\Services\PaymentService;
use App\Services\Payments\FlowGateway;
use App\Services\Payments\GatewayFactory;
use App\Services\Payments\GatewayNotConfiguredException;
use App\Services\Payments\MercadoPagoGateway;
use App\Services\Payments\WebpayGateway;
use CodeIgniter\Config\Services;
use Config\Payments;
use Tests\Support\AppTestCase;
use Tests\Support\FakeHttpClient;

/**
 * Pasarelas reales (Webpay Plus + Oneclick, Flow, Mercado Pago) contra un proveedor SIMULADO: qué piden, cómo firman,
 * cómo interpretan cada respuesta y que nada se acredita sin que el proveedor lo afirme.
 */
final class PaymentGatewaysTest extends AppTestCase
{
    private const WEBPAY   = ['webpayCommerceCode' => '597055555532', 'webpayApiKey' => 'WP-SECRET'];
    private const ONECLICK = ['webpayOneclickCommerceCode' => '597055555541', 'webpayOneclickApiKey' => 'OC-SECRET', 'webpayOneclickChildCode' => '597055555542'];
    private const FLOW     = ['flowApiKey' => 'FLOW-KEY', 'flowSecretKey' => 'FLOW-SECRET'];
    private const MP       = ['mercadopagoAccessToken' => 'APP_USR-123456-token'];

    private FakeHttpClient $http;

    protected function setUp(): void
    {
        parent::setUp();
        $this->http = new FakeHttpClient();
        Services::injectMock('curlrequest', $this->http);
    }

    protected function tearDown(): void
    {
        Services::reset();
        parent::tearDown();
    }

    // ---------------------------------------------------------------- Ayudas

    /** @param array<string, mixed> $values */
    private function config(array $values = []): Payments
    {
        $config         = new Payments();
        $config->driver = 'webpay,flow,mercadopago';
        foreach ($values as $name => $value) {
            $config->{$name} = $value;
        }

        return $config;
    }

    /** Servicio de pagos con esa configuración (también como servicio compartido, para los demás servicios). */
    private function payments(array $values): PaymentService
    {
        $service = new PaymentService(new GatewayFactory($this->config($values)));
        Services::injectMock('payments', $service);

        return $service;
    }

    private function plus(): \App\Entities\Plan
    {
        return service('plans')->find('plus');
    }

    /** @return array{0: PaymentService, 1: Payment, 2: User} */
    private function started(array $values, string $provider, array $checkoutResponses, bool $autoRenew = false): array
    {
        $service = $this->payments($values);
        $user    = $this->makeUser();
        foreach ($checkoutResponses as $response) {
            $this->http->queue($response[0], $response[1]);
        }

        $result = $service->startPlanCheckout($user, $this->plus(), 'monthly', $autoRenew, $provider);
        $this->assertTrue($result['ok'], (string) ($result['error'] ?? ''));

        return [$service, $result['payment'], $user];
    }

    /** @return array<string, mixed> cuerpo JSON enviado en la llamada n */
    private function sentJson(int $call): array
    {
        return json_decode((string) $this->http->calls[$call]['options']['body'], true) ?? [];
    }

    private function call(int $n): array
    {
        return $this->http->calls[$n];
    }

    // ---------------------------------------------------------------- Fábrica: qué proveedores se ofrecen

    public function testByDefaultAllThreeAreEnabledButNoneIsOfferedWithoutCredentials(): void
    {
        $factory = new GatewayFactory($this->config());

        $this->assertSame(['webpay', 'flow', 'mercadopago'], $factory->enabled());
        $this->assertSame([], $factory->available(), 'Sin credenciales no se ofrece ninguno: ningún botón de pago.');
        $this->assertFalse($factory->isAvailable());

        $this->expectException(GatewayNotConfiguredException::class);
        $factory->make();
    }

    public function testEachProviderAppearsOnlyWhenItsOwnCredentialsAreSet(): void
    {
        $this->assertSame(['webpay'], (new GatewayFactory($this->config(self::WEBPAY)))->available());
        $this->assertSame(['flow'], (new GatewayFactory($this->config(self::FLOW)))->available());
        $this->assertSame(['mercadopago'], (new GatewayFactory($this->config(self::MP)))->available());
        $this->assertSame(['webpay', 'flow', 'mercadopago'], (new GatewayFactory($this->config(self::WEBPAY + self::FLOW + self::MP)))->available());

        // Una credencial a medias no cuenta.
        $this->assertSame([], (new GatewayFactory($this->config(['webpayCommerceCode' => '597055555532'])))->available());
        $this->assertSame([], (new GatewayFactory($this->config(['flowApiKey' => 'solo-la-clave'])))->available());
    }

    public function testTheListInDriverControlsOrderAndWhatIsEnabled(): void
    {
        $all = self::WEBPAY + self::FLOW + self::MP;

        $this->assertSame(['mercadopago', 'flow'], (new GatewayFactory($this->config($all + ['driver' => ' MercadoPago , flow '])))->available());
        $this->assertSame(['flow'], (new GatewayFactory($this->config($all + ['driver' => 'flow'])))->available(), 'Lo que no está en la lista no se ofrece aunque tenga credenciales.');
        $this->assertSame(['flow'], (new GatewayFactory($this->config($all + ['driver' => 'flow,inventado,flow'])))->enabled(), 'Los nombres desconocidos y repetidos se descartan.');
    }

    public function testAnAdapterCanStillBeBuiltForExistingPaymentsEvenIfNoLongerOffered(): void
    {
        // Un webhook o un cobro recurrente de un pago antiguo no debe romperse porque el proveedor se quitó de la lista.
        $factory = new GatewayFactory($this->config(self::FLOW + ['driver' => 'webpay']));

        $this->assertSame([], $factory->available());
        $this->assertInstanceOf(FlowGateway::class, $factory->make('flow'));

        $this->expectException(GatewayNotConfiguredException::class);
        $factory->make('mercadopago');   // sin credenciales no hay adaptador utilizable
    }

    public function testTheFactoryBuildsTheRightAdapter(): void
    {
        $factory = new GatewayFactory($this->config(self::WEBPAY + self::FLOW + self::MP));

        $this->assertInstanceOf(WebpayGateway::class, $factory->make('webpay'));
        $this->assertInstanceOf(FlowGateway::class, $factory->make('flow'));
        $this->assertInstanceOf(MercadoPagoGateway::class, $factory->make('mercadopago'));
        $this->assertSame('webpay', $factory->make()->name(), 'Sin indicar proveedor, el primero disponible.');
    }

    public function testOnlyProvidersThatCanSaveACardOfferAutoRenewal(): void
    {
        $service = $this->payments(self::WEBPAY + self::FLOW + self::MP);

        $this->assertSame(['webpay', 'flow', 'mercadopago'], array_column($service->providers(), 'code'));
        $this->assertSame(['flow'], array_column($service->providers(true), 'code'), 'Webpay sin Oneclick y Mercado Pago no guardan tarjeta.');
        $this->assertTrue($service->isRecurringAvailable());

        $withOneclick = $this->payments(self::WEBPAY + self::ONECLICK + self::FLOW + self::MP);
        $this->assertSame(['webpay', 'flow'], array_column($withOneclick->providers(true), 'code'));

        $onlyMp = $this->payments(self::MP);
        $this->assertFalse($onlyMp->isRecurringAvailable());
    }

    public function testTheAdminStatusExplainsWhatIsMissingWithoutExposingSecrets(): void
    {
        $status = [];
        foreach ($this->payments(self::FLOW + ['driver' => 'webpay,flow,mercadopago'])->providerStatus() as $row) {
            $status[$row['code']] = $row;
        }

        $this->assertTrue($status['flow']['available']);
        $this->assertSame([], $status['flow']['missing']);
        $this->assertTrue($status['flow']['recurring']);
        $this->assertFalse($status['webpay']['available']);
        $this->assertSame(['payments.webpayCommerceCode', 'payments.webpayApiKey'], $status['webpay']['missing']);
        $this->assertSame(['payments.mercadopagoAccessToken'], $status['mercadopago']['missing']);
        $this->assertArrayNotHasKey('mock', $status, 'El sandbox solo se muestra si se habilitó a propósito.');
        $this->assertStringNotContainsString('FLOW-SECRET', json_encode($status));
    }

    public function testAnUnavailableOrNonRecurringProviderCannotBeUsedForACheckout(): void
    {
        $service = $this->payments(self::FLOW + self::MP);
        $user    = $this->makeUser();

        $unavailable = $service->startPlanCheckout($user, $this->plus(), 'monthly', false, 'webpay');
        $this->assertFalse($unavailable['ok']);
        $this->assertStringContainsString('no está disponible', $unavailable['error']);

        $noRecurring = $service->startPlanCheckout($user, $this->plus(), 'monthly', true, 'mercadopago');
        $this->assertFalse($noRecurring['ok']);
        $this->assertStringContainsString('no admite renovación automática', $noRecurring['error']);

        $this->assertSame([], $this->http->calls, 'No se llamó a ningún proveedor.');
    }

    public function testAutoRenewalWithoutAChosenProviderPicksTheFirstOneThatSupportsIt(): void
    {
        [$service, $payment] = $this->started(
            self::WEBPAY + self::FLOW,
            'flow',
            [[200, ['customerId' => 'cus_1']], [200, ['url' => 'https://sandbox.flow.cl/app/customer/register', 'token' => 'REG1']]],
            true,
        );
        $this->assertSame('flow', $payment->provider);

        // Sin indicar proveedor: Webpay es el primero pero no guarda tarjetas, así que se usa Flow.
        $this->http->queue(200, ['customerId' => 'cus_2'])->queue(200, ['url' => 'https://sandbox.flow.cl/app/customer/register', 'token' => 'REG2']);
        $auto = $service->startPlanCheckout($this->makeUser(), $this->plus(), 'monthly', true);
        $this->assertTrue($auto['ok'], (string) ($auto['error'] ?? ''));
        $this->assertSame('flow', $auto['payment']->provider);
    }

    // ---------------------------------------------------------------- Webpay Plus

    public function testWebpayCreatesTheTransactionWithTheDocumentedRequest(): void
    {
        $this->http->queue(200, ['token' => 'TOKEN-ABC', 'url' => 'https://webpay3gint.transbank.cl/webpayserver/initTransaction']);
        $service = $this->payments(self::WEBPAY);
        $user    = $this->makeUser();

        $result  = $service->startPlanCheckout($user, $this->plus(), 'monthly', false, 'webpay');
        $payment = $result['payment'];

        $this->assertTrue($result['ok']);
        $this->assertSame('https://webpay3gint.transbank.cl/webpayserver/initTransaction?token_ws=TOKEN-ABC', $result['url']);
        $this->assertSame('TOKEN-ABC', $payment->provider_reference);
        $this->assertSame('webpay', $payment->provider);
        $this->assertSame('plus', $payment->metadata['webpay_flow']);

        $call = $this->call(0);
        $this->assertSame('POST', $call['method']);
        $this->assertSame('https://webpay3gint.transbank.cl/rswebpaytransaction/api/webpay/v1.2/transactions', $call['url'], 'En desarrollo se usa el entorno de integración.');
        $this->assertSame('597055555532', $call['options']['headers']['Tbk-Api-Key-Id']);
        $this->assertSame('WP-SECRET', $call['options']['headers']['Tbk-Api-Key-Secret']);

        $body = $this->sentJson(0);
        $this->assertSame($payment->transaction_id, $body['buy_order']);
        $this->assertLessThanOrEqual(26, strlen($body['buy_order']), 'Webpay limita el buy_order a 26 caracteres.');
        $this->assertSame(4990, $body['amount']);
        $this->assertSame('u' . $user->id, $body['session_id']);
        $this->assertSame(site_url('pagos/retorno/' . $payment->transaction_id), $body['return_url']);
    }

    public function testWebpayUsesTheProductionHostWhenConfiguredForIt(): void
    {
        $this->http->queue(200, ['token' => 'T', 'url' => 'https://webpay3g.transbank.cl/webpayserver/initTransaction']);
        $this->payments(self::WEBPAY + ['webpayEnvironment' => 'production'])->startPlanCheckout($this->makeUser(), $this->plus(), 'monthly', false, 'webpay');

        $this->assertStringStartsWith('https://webpay3g.transbank.cl/', $this->call(0)['url']);
    }

    public function testAProviderErrorWhenCreatingTheCheckoutShowsAGenericMessageAndMarksThePaymentFailed(): void
    {
        $this->http->queue(500, 'Internal error con datos internos');
        $service = $this->payments(self::WEBPAY);
        $user    = $this->makeUser();

        $result = $service->startPlanCheckout($user, $this->plus(), 'monthly', false, 'webpay');

        $this->assertFalse($result['ok']);
        $this->assertStringNotContainsString('internos', $result['error']);
        $this->assertSame('failed', $service->history($user->id)[0]->status);
    }

    private function approvedCommit(Payment $payment, array $override = []): array
    {
        return $override + [
            'vci' => 'TSY', 'amount' => 4990, 'status' => 'AUTHORIZED', 'buy_order' => $payment->transaction_id, 'session_id' => 'u1', 'card_detail' => ['card_number' => '6623'],
            'accounting_date' => '1005', 'transaction_date' => '2026-10-05T12:00:00.000Z', 'authorization_code' => '1213', 'payment_type_code' => 'VN', 'response_code' => 0, 'installments_number' => 0,
        ];
    }

    public function testWebpayConfirmsOnReturnAndActivatesThePlan(): void
    {
        [$service, $payment, $user] = $this->started(self::WEBPAY, 'webpay', [[200, ['token' => 'TOK', 'url' => 'https://webpay3gint.transbank.cl/x']]]);
        $this->http->queue(200, $this->approvedCommit($payment));

        $paid = $service->handleReturn($payment->transaction_id, ['token_ws' => 'TOK']);

        $this->assertSame('paid', $paid->status);
        $this->assertSame('plus', service('plans')->planFor($user->id)->code);
        $this->assertSame('1213', $paid->metadata['authorization_code']);
        $this->assertSame('6623', $paid->metadata['card_last4']);

        $commit = $this->call(1);
        $this->assertSame('PUT', $commit['method']);
        $this->assertSame('https://webpay3gint.transbank.cl/rswebpaytransaction/api/webpay/v1.2/transactions/TOK', $commit['url']);
        $this->assertSame('{}', $commit['options']['body'], 'Transbank espera un objeto vacío, no un arreglo.');
    }

    public function testReopeningTheReturnPageDoesNotCommitTwiceOrCreditTwice(): void
    {
        [$service, $payment, $user] = $this->started(self::WEBPAY, 'webpay', [[200, ['token' => 'TOK', 'url' => 'https://webpay3gint.transbank.cl/x']]]);
        $this->http->queue(200, $this->approvedCommit($payment));

        $service->handleReturn($payment->transaction_id, ['token_ws' => 'TOK']);
        $calls = count($this->http->calls);
        $again = $service->handleReturn($payment->transaction_id, ['token_ws' => 'TOK']);

        $this->assertSame('paid', $again->status);
        $this->assertCount($calls, $this->http->calls, 'Un pago ya liquidado no vuelve a consultar al proveedor.');
        $this->assertSame(1, db_connect()->table('subscriptions')->where('user_id', $user->id)->countAllResults());
    }

    public function testWebpayRejectionsAreRecordedWithoutActivatingAnything(): void
    {
        [$service, $payment, $user] = $this->started(self::WEBPAY, 'webpay', [[200, ['token' => 'TOK', 'url' => 'https://webpay3gint.transbank.cl/x']]]);
        $this->http->queue(200, $this->approvedCommit($payment, ['status' => 'FAILED', 'response_code' => -1]));

        $result = $service->handleReturn($payment->transaction_id, ['token_ws' => 'TOK']);

        $this->assertSame('failed', $result->status);
        $this->assertStringContainsString('-1', (string) $result->failure_reason);
        $this->assertSame('free', service('plans')->planFor($user->id)->code);
    }

    public function testAResponseCodeOfZeroAloneIsNotEnoughWithoutTheAuthorizedStatus(): void
    {
        [$service, $payment] = $this->started(self::WEBPAY, 'webpay', [[200, ['token' => 'TOK', 'url' => 'https://webpay3gint.transbank.cl/x']]]);
        $this->http->queue(200, $this->approvedCommit($payment, ['status' => 'INITIALIZED']));

        $this->assertSame('failed', $service->handleReturn($payment->transaction_id, ['token_ws' => 'TOK'])->status);
    }

    public function testAConfirmedAmountDifferentFromTheOneChargedIsNeverCredited(): void
    {
        [$service, $payment, $user] = $this->started(self::WEBPAY, 'webpay', [[200, ['token' => 'TOK', 'url' => 'https://webpay3gint.transbank.cl/x']]]);
        $this->http->queue(200, $this->approvedCommit($payment, ['amount' => 100]));

        $result = $service->handleReturn($payment->transaction_id, ['token_ws' => 'TOK']);

        $this->assertSame('failed', $result->status);
        $this->assertSame('free', service('plans')->planFor($user->id)->code);
    }

    public function testAWebpayTokenFromAnotherOperationIsIgnored(): void
    {
        [$service, $payment] = $this->started(self::WEBPAY, 'webpay', [[200, ['token' => 'TOK', 'url' => 'https://webpay3gint.transbank.cl/x']]]);
        $calls = count($this->http->calls);

        $result = $service->handleReturn($payment->transaction_id, ['token_ws' => 'TOKEN-DE-OTRA-COMPRA']);

        $this->assertSame('pending', $result->status);
        $this->assertCount($calls, $this->http->calls, 'No se confirmó nada con un token ajeno.');
    }

    public function testWebpayAbortTimeoutAndFormErrorFollowTheDocumentedParameters(): void
    {
        $cases = [
            'abandonó (TBK_TOKEN)'      => [['TBK_TOKEN' => 'X', 'TBK_ORDEN_COMPRA' => 'Y', 'TBK_ID_SESION' => 'Z'], 'cancelled'],
            'venció el tiempo'          => [['TBK_ORDEN_COMPRA' => 'Y', 'TBK_ID_SESION' => 'Z'], 'cancelled'],
            'error del formulario'      => [['token_ws' => 'TOK', 'TBK_TOKEN' => 'X', 'TBK_ORDEN_COMPRA' => 'Y', 'TBK_ID_SESION' => 'Z'], 'failed'],
            'sin parámetros'            => [[], 'cancelled'],
        ];

        foreach ($cases as $label => [$params, $expected]) {
            [$service, $payment] = $this->started(self::WEBPAY, 'webpay', [[200, ['token' => 'TOK', 'url' => 'https://webpay3gint.transbank.cl/x']]]);
            $calls = count($this->http->calls);

            $this->assertSame($expected, $service->handleReturn($payment->transaction_id, $params)->status, $label);
            $this->assertCount($calls, $this->http->calls, "{$label}: no hay nada que confirmar con Transbank.");
        }
    }

    public function testIfTheCommitWasAlreadyDoneTheStateIsQueriedInstead(): void
    {
        [$service, $payment] = $this->started(self::WEBPAY, 'webpay', [[200, ['token' => 'TOK', 'url' => 'https://webpay3gint.transbank.cl/x']]]);
        $this->http->queue(422, ['error_message' => 'Transaction already locked by another process'])->queue(200, $this->approvedCommit($payment));

        $result = $service->handleReturn($payment->transaction_id, ['token_ws' => 'TOK']);

        $this->assertSame('paid', $result->status);
        $this->assertSame('GET', $this->call(2)['method'], 'Tras el error de la segunda confirmación se consulta el estado.');
    }

    public function testAnExpiredWebpayTokenEndsAsFailed(): void
    {
        [$service, $payment] = $this->started(self::WEBPAY, 'webpay', [[200, ['token' => 'TOK', 'url' => 'https://webpay3gint.transbank.cl/x']]]);
        $this->http->queue(422, ['error_message' => 'expired'])->queue(422, ['error_message' => 'expired']);

        $this->assertSame('failed', $service->handleReturn($payment->transaction_id, ['token_ws' => 'TOK'])->status);
    }

    public function testAnOutageDuringTheCommitKeepsThePaymentPendingForARetry(): void
    {
        [$service, $payment] = $this->started(self::WEBPAY, 'webpay', [[200, ['token' => 'TOK', 'url' => 'https://webpay3gint.transbank.cl/x']]]);
        $this->http->queue(503, 'Service Unavailable');

        $this->assertSame('pending', $service->handleReturn($payment->transaction_id, ['token_ws' => 'TOK'])->status, 'No se da por fallido: pudo haberse aprobado.');

        // Cuando Transbank vuelve, el mismo retorno se puede reintentar.
        $this->http->queue(200, $this->approvedCommit($payment));
        $this->assertSame('paid', $service->handleReturn($payment->transaction_id, ['token_ws' => 'TOK'])->status);
    }

    public function testWebpayHasNoWebhook(): void
    {
        $service = $this->payments(self::WEBPAY);
        $result  = $service->handleNotification('webpay', ['token_ws' => 'x']);

        $this->assertFalse($result['ok']);
    }

    // ---------------------------------------------------------------- Webpay Oneclick (renovación automática)

    public function testOneclickStartsTheInscriptionAndHandsTheBrowserAFormToPostToTransbank(): void
    {
        $this->http->queue(200, ['token' => 'INS-TOKEN', 'url_webpay' => 'https://webpay3gint.transbank.cl/webpayserver/bp_inscription.cgi']);
        $service = $this->payments(self::WEBPAY + self::ONECLICK);
        $user    = $this->makeUser();

        $result  = $service->startPlanCheckout($user, $this->plus(), 'monthly', true, 'webpay');
        $payment = $result['payment'];

        $this->assertTrue($result['ok'], (string) ($result['error'] ?? ''));
        $this->assertSame(site_url('pagos/ir/' . $payment->transaction_id), $result['url'], 'Webpay exige POST: el cliente pasa por la página que envía el formulario.');
        $this->assertSame('oneclick', $payment->metadata['webpay_flow']);
        $this->assertSame(['action' => 'https://webpay3gint.transbank.cl/webpayserver/bp_inscription.cgi', 'fields' => ['TBK_TOKEN' => 'INS-TOKEN']], $payment->metadata['redirect_form']);

        $call = $this->call(0);
        $this->assertSame('https://webpay3gint.transbank.cl/rswebpaytransaction/api/oneclick/v1.2/inscriptions', $call['url']);
        $this->assertSame('597055555541', $call['options']['headers']['Tbk-Api-Key-Id'], 'Oneclick usa su propio código de comercio, no el de Webpay Plus.');
        $this->assertSame('OC-SECRET', $call['options']['headers']['Tbk-Api-Key-Secret']);
        $this->assertSame(['username' => 'yb' . $user->id, 'email' => $user->email, 'response_url' => site_url('pagos/retorno/' . $payment->transaction_id)], $this->sentJson(0));
    }

    /** @return array{0: PaymentService, 1: Payment, 2: User} */
    private function oneclickStarted(): array
    {
        return $this->started(
            self::WEBPAY + self::ONECLICK,
            'webpay',
            [[200, ['token' => 'INS', 'url_webpay' => 'https://webpay3gint.transbank.cl/webpayserver/bp_inscription.cgi']]],
            true,
        );
    }

    private function inscriptionFinished(): array
    {
        return ['response_code' => 0, 'tbk_user' => 'TBK-USER-0001', 'authorization_code' => '1234', 'card_type' => 'Visa', 'card_number' => '6623'];
    }

    private function oneclickCharge(Payment $payment, string $status = 'AUTHORIZED', int $code = 0): array
    {
        return ['buy_order' => $payment->transaction_id, 'card_detail' => ['card_number' => '6623'], 'details' => [[
            'amount' => 4990, 'status' => $status, 'authorization_code' => '654321', 'payment_type_code' => 'VN', 'response_code' => $code,
            'installments_number' => 1, 'commerce_code' => '597055555542', 'buy_order' => $payment->transaction_id,
        ]]];
    }

    public function testOneclickReturnRegistersTheCardChargesTheFirstPeriodAndTurnsOnAutoRenewal(): void
    {
        [$service, $payment, $user] = $this->oneclickStarted();
        $this->http->queue(200, $this->inscriptionFinished())->queue(200, $this->oneclickCharge($payment));

        $paid = $service->handleReturn($payment->transaction_id, ['TBK_TOKEN' => 'INS']);

        $this->assertSame('paid', $paid->status);

        $finish = $this->call(1);
        $this->assertSame('PUT', $finish['method']);
        $this->assertStringEndsWith('/oneclick/v1.2/inscriptions/INS', $finish['url']);

        $charge = $this->call(2);
        $this->assertStringEndsWith('/oneclick/v1.2/transactions', $charge['url']);
        $body = $this->sentJson(2);
        $this->assertSame('TBK-USER-0001', $body['tbk_user']);
        $this->assertSame('yb' . $user->id, $body['username']);
        $this->assertSame($payment->transaction_id, $body['buy_order']);
        $this->assertSame('597055555542', $body['details'][0]['commerce_code'], 'Se cobra en la tienda hija configurada.');
        $this->assertSame(4990, $body['details'][0]['amount']);

        $methods = service('paymentMethods')->forUser($user->id);
        $this->assertCount(1, $methods);
        $this->assertSame('6623', $methods[0]['last4']);
        $this->assertSame('Visa', $methods[0]['brand']);
        $this->assertSame('TBK-USER-0001', service('paymentMethods')->token((int) $methods[0]['id']));

        $sub = service('plans')->activeSubscription($user->id);
        $this->assertTrue($sub->auto_renew);
        $this->assertSame((int) $methods[0]['id'], $sub->payment_method_id);

        $this->assertStringNotContainsString('TBK-USER-0001', (string) db_connect()->table('payments')->where('id', $payment->id)->get()->getRow()->metadata, 'El token no queda en el pago.');
    }

    public function testIfTheFirstOneclickChargeFailsTheCardIsRemovedFromTransbankAndNothingIsSaved(): void
    {
        [$service, $payment, $user] = $this->oneclickStarted();
        $this->http->queue(200, $this->inscriptionFinished())->queue(200, $this->oneclickCharge($payment, 'FAILED', -1))->queue(204, '');

        $result = $service->handleReturn($payment->transaction_id, ['TBK_TOKEN' => 'INS']);

        $this->assertSame('failed', $result->status);
        $this->assertSame([], service('paymentMethods')->forUser($user->id));
        $this->assertNull(service('plans')->activeSubscription($user->id));

        $delete = $this->call(3);
        $this->assertSame('DELETE', $delete['method']);
        $this->assertSame(['tbk_user' => 'TBK-USER-0001', 'username' => 'yb' . $user->id], json_decode((string) $delete['options']['body'], true));
    }

    public function testOneclickRegistrationRefusedByTransbankFailsTheCheckout(): void
    {
        [$service, $payment, $user] = $this->oneclickStarted();
        $this->http->queue(200, ['response_code' => -96]);

        $this->assertSame('failed', $service->handleReturn($payment->transaction_id, ['TBK_TOKEN' => 'INS'])->status);
        $this->assertSame([], service('paymentMethods')->forUser($user->id));
    }

    public function testCancellingTheOneclickInscriptionCancelsThePayment(): void
    {
        [$service, $payment] = $this->oneclickStarted();

        $this->assertSame('cancelled', $service->handleReturn($payment->transaction_id, [])->status);
    }

    public function testChangingTheCardWithOneclickChargesNothing(): void
    {
        [$service, $firstPayment, $user] = $this->oneclickStarted();
        $this->http->queue(200, $this->inscriptionFinished())->queue(200, $this->oneclickCharge($firstPayment));
        $service->handleReturn($firstPayment->transaction_id, ['TBK_TOKEN' => 'INS']);
        $sub = service('plans')->activeSubscription($user->id);

        $this->http->queue(200, ['token' => 'INS2', 'url_webpay' => 'https://webpay3gint.transbank.cl/webpayserver/bp_inscription.cgi']);
        $update = $service->startCardUpdate($user, $sub, 'webpay');
        $this->assertTrue($update['ok'], (string) ($update['error'] ?? ''));

        $before = count($this->http->calls);
        $this->http->queue(200, ['response_code' => 0, 'tbk_user' => 'TBK-USER-0002', 'card_type' => 'MasterCard', 'card_number' => '1111']);
        $result = $service->handleReturn($update['payment']->transaction_id, ['TBK_TOKEN' => 'INS2']);

        $this->assertSame('paid', $result->status);
        $this->assertCount($before + 1, $this->http->calls, 'Solo se terminó la inscripción: no se llamó a «authorize».');
        $this->assertSame('1111', service('paymentMethods')->forUser($user->id)[0]['last4']);
    }

    public function testOneclickChargesAStoredCardAndReportsRejectionsWithoutThrowing(): void
    {
        $service = $this->payments(self::WEBPAY + self::ONECLICK);
        $gateway = (new GatewayFactory($this->config(self::WEBPAY + self::ONECLICK)))->make('webpay');
        $user    = $this->makeUser();
        $payment = $this->fakePayment($user, 'YBR-7-20261005-1');

        $this->http->queue(200, $this->oneclickCharge($payment));
        $ok = $gateway->chargeStoredMethod('TBK-USER-0001', $payment);
        $this->assertSame(['status' => 'paid', 'provider_reference' => '654321', 'failure_reason' => null], $ok);

        $this->http->queue(200, $this->oneclickCharge($payment, 'FAILED', -1));
        $declined = $gateway->chargeStoredMethod('TBK-USER-0001', $payment);
        $this->assertSame('failed', $declined['status']);

        $this->http->queue(422, ['error_message' => 'tbk_user inválido']);
        $invalid = $gateway->chargeStoredMethod('TBK-USER-0001', $payment);
        $this->assertSame('failed', $invalid['status']);
        $this->assertStringContainsString('inválido', $invalid['failure_reason']);

        $this->http->queue(500, 'boom');
        $this->expectException(\RuntimeException::class);
        $gateway->chargeStoredMethod('TBK-USER-0001', $payment);
    }

    public function testOneclickReconcilesAChargeByItsBuyOrder(): void
    {
        $gateway = (new GatewayFactory($this->config(self::WEBPAY + self::ONECLICK)))->make('webpay');
        $payment = $this->fakePayment($this->makeUser(), 'YBR-7-20261005-1');

        $this->http->queue(200, $this->oneclickCharge($payment));
        $this->assertSame('paid', $gateway->lookupCharge('YBR-7-20261005-1')['status']);
        $this->assertStringEndsWith('/oneclick/v1.2/transactions/YBR-7-20261005-1', $this->call(0)['url']);

        $this->http->queue(200, $this->oneclickCharge($payment, 'REVERSED'));
        $this->assertSame('failed', $gateway->lookupCharge('YBR-7-20261005-1')['status']);

        $this->http->queue(200, $this->oneclickCharge($payment, 'INITIALIZED'));
        $this->assertSame('pending', $gateway->lookupCharge('YBR-7-20261005-1')['status']);

        $this->http->queue(404, ['error_message' => 'no existe']);
        $this->assertSame('failed', $gateway->lookupCharge('YBR-7-20261005-1')['status'], 'Si Transbank no tiene registro, el cobro nunca ocurrió.');
    }

    public function testWebpayWithoutOneclickCannotSaveACard(): void
    {
        $gateway = (new GatewayFactory($this->config(self::WEBPAY)))->make('webpay');

        $this->assertFalse($gateway->supportsRecurring());
        $payment = $this->fakePayment($this->makeUser(), 'YB-261005-ABCDEF1234');
        $this->expectException(GatewayNotConfiguredException::class);
        $gateway->createCheckout($payment, ['save_method' => true, 'return_url' => 'https://x.example/r']);
    }

    public function testAnOverlongTransactionIdIsRefusedBeforeCallingWebpay(): void
    {
        $gateway = (new GatewayFactory($this->config(self::WEBPAY)))->make('webpay');
        $payment = $this->fakePayment($this->makeUser(), 'YB-' . str_repeat('X', 40));

        $this->expectException(\RuntimeException::class);
        $gateway->createCheckout($payment, ['return_url' => 'https://x.example/r']);
    }

    // ---------------------------------------------------------------- Flow

    /** Parámetros que Flow recibió en la llamada n (GET: query; POST: formulario). */
    private function flowParams(int $call): array
    {
        $options = $this->call($call)['options'];

        return $options['query'] ?? $options['form_params'] ?? [];
    }

    private function flowSignatureIsValid(array $params, string $secret = 'FLOW-SECRET'): bool
    {
        $signature = $params['s'] ?? '';
        unset($params['s']);
        ksort($params);
        $toSign = '';
        foreach ($params as $name => $value) {
            $toSign .= $name . $value;
        }

        return $signature !== '' && hash_equals(hash_hmac('sha256', $toSign, $secret), $signature);
    }

    public function testFlowSignsEveryRequestAlphabeticallyWithTheSecretKey(): void
    {
        $gateway = (new GatewayFactory($this->config(self::FLOW)))->make('flow');

        $one = $gateway->sign(['commerceOrder' => 'A1', 'apiKey' => 'K', 'amount' => '100']);
        $two = $gateway->sign(['amount' => '100', 'apiKey' => 'K', 'commerceOrder' => 'A1']);

        $this->assertSame($one, $two, 'El orden de entrada no importa: se ordena por nombre.');
        $this->assertSame(hash_hmac('sha256', 'amount100apiKeyKcommerceOrderA1', 'FLOW-SECRET'), $one);
        $this->assertSame($one, $gateway->sign(['commerceOrder' => 'A1', 'apiKey' => 'K', 'amount' => '100', 's' => 'ignorada']), 'La propia firma no se firma.');
    }

    public function testFlowCreatesThePaymentWithASignedRequest(): void
    {
        [$service, $payment, $user] = $this->started(self::FLOW, 'flow', [[200, ['url' => 'https://sandbox.flow.cl/app/web/pay.php', 'token' => 'FLOWTOK', 'flowOrder' => 1234]]]);

        $this->assertSame('FLOWTOK', $payment->provider_reference);
        $this->assertSame('pay', $payment->metadata['flow_flow']);

        $call = $this->call(0);
        $this->assertSame('POST', $call['method']);
        $this->assertSame('https://sandbox.flow.cl/api/payment/create', $call['url'], 'En desarrollo se usa el sandbox de Flow.');

        $params = $this->flowParams(0);
        $this->assertSame('FLOW-KEY', $params['apiKey']);
        $this->assertSame($payment->transaction_id, $params['commerceOrder']);
        $this->assertSame(4990, $params['amount']);
        $this->assertSame('CLP', $params['currency']);
        $this->assertSame($user->email, $params['email']);
        $this->assertSame(site_url('pagos/webhook/flow'), $params['urlConfirmation']);
        $this->assertSame(site_url('pagos/retorno/' . $payment->transaction_id), $params['urlReturn']);
        $this->assertTrue($this->flowSignatureIsValid($params), 'La firma debe corresponder a los parámetros enviados.');

        $started = $service->find($payment->transaction_id);
        $this->assertSame('FLOWTOK', $started->provider_reference);
    }

    public function testFlowUsesTheProductionHostWhenConfiguredForIt(): void
    {
        $this->started(self::FLOW + ['flowEnvironment' => 'production'], 'flow', [[200, ['url' => 'https://www.flow.cl/app/web/pay.php', 'token' => 'T']]]);

        $this->assertSame('https://www.flow.cl/api/payment/create', $this->call(0)['url']);
    }

    public function testFlowRedirectsToTheUrlWithTheToken(): void
    {
        $service = $this->payments(self::FLOW);
        $this->http->queue(200, ['url' => 'https://sandbox.flow.cl/app/web/pay.php', 'token' => 'TOK 1', 'flowOrder' => 1]);

        $result = $service->startPlanCheckout($this->makeUser(), $this->plus(), 'monthly', false, 'flow');

        $this->assertSame('https://sandbox.flow.cl/app/web/pay.php?token=TOK%201', $result['url']);
    }

    private function flowStatus(Payment $payment, int $status = 2, array $override = []): array
    {
        return $override + ['flowOrder' => 987, 'commerceOrder' => $payment->transaction_id, 'requestDate' => '2026-10-05 12:00:00', 'status' => $status, 'subject' => 'Plan', 'currency' => 'CLP', 'amount' => '4990', 'payer' => 'a@b.cl'];
    }

    public function testFlowConfirmationWebhookQueriesTheStatusAndCreditsOnlyWhatFlowSays(): void
    {
        [$service, $payment, $user] = $this->started(self::FLOW, 'flow', [[200, ['url' => 'https://sandbox.flow.cl/app/web/pay.php', 'token' => 'FLOWTOK']]]);
        $this->http->queue(200, $this->flowStatus($payment));

        $result = $service->handleNotification('flow', ['token' => 'FLOWTOK']);

        $this->assertTrue($result['ok']);
        $this->assertSame('paid', $result['payment']->status);
        $this->assertSame('987', $result['payment']->provider_reference);
        $this->assertSame('plus', service('plans')->planFor($user->id)->code);

        $query = $this->call(1);
        $this->assertSame('GET', $query['method']);
        $this->assertSame('https://sandbox.flow.cl/api/payment/getStatus', $query['url']);
        $params = $this->flowParams(1);
        $this->assertSame('FLOWTOK', $params['token']);
        $this->assertTrue($this->flowSignatureIsValid($params), 'La consulta también va firmada.');
    }

    public function testFlowStatusesMapToThePaymentStates(): void
    {
        $expected = [1 => 'pending', 2 => 'paid', 3 => 'failed', 4 => 'cancelled'];

        foreach ($expected as $flowStatus => $state) {
            [$service, $payment] = $this->started(self::FLOW, 'flow', [[200, ['url' => 'https://sandbox.flow.cl/app/web/pay.php', 'token' => 'T' . $flowStatus]]]);
            $this->http->queue(200, $this->flowStatus($payment, $flowStatus));

            $result = $service->handleNotification('flow', ['token' => 'T' . $flowStatus]);

            $this->assertTrue($result['ok']);
            $this->assertSame($state, $result['payment']->status, "Estado de Flow {$flowStatus}");
        }
    }

    public function testFlowWebhookWithoutAKnownTokenIsRejected(): void
    {
        $service = $this->payments(self::FLOW);

        $this->assertFalse($service->handleNotification('flow', [])['ok'], 'Sin token.');

        $this->http->queue(400, ['code' => 105, 'message' => 'Invalid token']);
        $this->assertFalse($service->handleNotification('flow', ['token' => 'inventado'])['ok'], 'Flow no lo reconoce.');
    }

    public function testFlowStatusForAnotherMerchantOrderCannotSettleThisPayment(): void
    {
        [$service, $payment] = $this->started(self::FLOW, 'flow', [[200, ['url' => 'https://sandbox.flow.cl/app/web/pay.php', 'token' => 'FLOWTOK']]]);
        $this->http->queue(200, $this->flowStatus($payment, 2, ['commerceOrder' => 'YB-OTRA-COMPRA']));

        $result = $service->handleNotification('flow', ['token' => 'FLOWTOK']);

        $this->assertFalse($result['ok'], 'Una orden que no existe aquí se rechaza.');
        $this->assertSame('pending', $service->find($payment->transaction_id)->status);
    }

    public function testFlowReturnConfirmsThePaymentAndIgnoresForeignTokens(): void
    {
        [$service, $payment, $user] = $this->started(self::FLOW, 'flow', [[200, ['url' => 'https://sandbox.flow.cl/app/web/pay.php', 'token' => 'FLOWTOK']]]);
        $calls = count($this->http->calls);

        // Un token de OTRA operación (de otra persona) no sirve para este pago: se ignora sin llamar a Flow.
        $this->assertSame('pending', $service->handleReturn($payment->transaction_id, ['token' => 'TOKEN-AJENO'])->status);
        $this->assertCount($calls, $this->http->calls);

        $this->http->queue(200, $this->flowStatus($payment));
        $this->assertSame('paid', $service->handleReturn($payment->transaction_id, ['token' => 'FLOWTOK'])->status);
        $this->assertSame('plus', service('plans')->planFor($user->id)->code);
    }

    public function testFlowReturnWithoutATokenLeavesThePaymentPending(): void
    {
        [$service, $payment] = $this->started(self::FLOW, 'flow', [[200, ['url' => 'https://sandbox.flow.cl/app/web/pay.php', 'token' => 'FLOWTOK']]]);

        $this->assertSame('pending', $service->handleReturn($payment->transaction_id, [])->status);
    }

    public function testFlowAmountDifferentFromTheOneChargedIsNeverCredited(): void
    {
        [$service, $payment, $user] = $this->started(self::FLOW, 'flow', [[200, ['url' => 'https://sandbox.flow.cl/app/web/pay.php', 'token' => 'FLOWTOK']]]);
        $this->http->queue(200, $this->flowStatus($payment, 2, ['amount' => '50']));

        $this->assertSame('failed', $service->handleReturn($payment->transaction_id, ['token' => 'FLOWTOK'])->status);
        $this->assertSame('free', service('plans')->planFor($user->id)->code);
    }

    // ---- Flow: renovación automática

    /** @return array{0: PaymentService, 1: Payment, 2: User} */
    private function flowRegistrationStarted(): array
    {
        return $this->started(
            self::FLOW,
            'flow',
            [[200, ['customerId' => 'cus_flow_1']], [200, ['url' => 'https://sandbox.flow.cl/app/customer/register', 'token' => 'REGTOK']]],
            true,
        );
    }

    public function testFlowRegistersTheCustomerAndSendsHimToSaveTheCard(): void
    {
        [, $payment, $user] = $this->flowRegistrationStarted();

        $this->assertSame('register', $payment->metadata['flow_flow']);
        $this->assertSame('cus_flow_1', $payment->metadata['flow_customer_id']);
        $this->assertSame('REGTOK', $payment->provider_reference);

        $this->assertStringEndsWith('/api/customer/create', $this->call(0)['url']);
        $create = $this->flowParams(0);
        $this->assertSame($user->email, $create['email']);
        $this->assertSame('yb' . $user->id . '-' . $payment->transaction_id, $create['externalId']);
        $this->assertTrue($this->flowSignatureIsValid($create));

        $this->assertStringEndsWith('/api/customer/register', $this->call(1)['url']);
        $register = $this->flowParams(1);
        $this->assertSame('cus_flow_1', $register['customerId']);
        $this->assertSame(site_url('pagos/retorno/' . $payment->transaction_id), $register['url_return']);
    }

    public function testFlowReturnFromTheCardRegistrationChargesTheFirstPeriodAndSavesTheCustomerAsTheToken(): void
    {
        [$service, $payment, $user] = $this->flowRegistrationStarted();
        $this->http->queue(200, ['status' => '1', 'customerId' => 'cus_flow_1', 'creditCardType' => 'Visa', 'last4CardDigits' => '0366'])
            ->queue(200, $this->flowStatus($payment));

        $paid = $service->handleReturn($payment->transaction_id, ['token' => 'REGTOK']);

        $this->assertSame('paid', $paid->status);
        $this->assertStringEndsWith('/api/customer/getRegisterStatus', $this->call(2)['url']);

        $charge = $this->flowParams(3);
        $this->assertStringEndsWith('/api/customer/charge', $this->call(3)['url']);
        $this->assertSame('cus_flow_1', $charge['customerId']);
        $this->assertSame($payment->transaction_id, $charge['commerceOrder']);
        $this->assertSame(4990, $charge['amount']);
        $this->assertTrue($this->flowSignatureIsValid($charge));

        $method = service('paymentMethods')->forUser($user->id)[0];
        $this->assertSame('0366', $method['last4']);
        $this->assertSame('Visa', $method['brand']);
        $this->assertSame('cus_flow_1', service('paymentMethods')->token((int) $method['id']));
        $this->assertTrue(service('plans')->activeSubscription($user->id)->auto_renew);
    }

    public function testIfFlowRejectsTheFirstChargeTheCardIsUnregisteredAndNothingIsSaved(): void
    {
        [$service, $payment, $user] = $this->flowRegistrationStarted();
        $this->http->queue(200, ['status' => '1', 'customerId' => 'cus_flow_1', 'creditCardType' => 'Visa', 'last4CardDigits' => '0366'])
            ->queue(200, $this->flowStatus($payment, 3))
            ->queue(200, ['customerId' => 'cus_flow_1', 'status' => 0]);

        $this->assertSame('failed', $service->handleReturn($payment->transaction_id, ['token' => 'REGTOK'])->status);

        $this->assertStringEndsWith('/api/customer/unRegister', $this->call(4)['url']);
        $this->assertSame([], service('paymentMethods')->forUser($user->id));
    }

    public function testFlowRegistrationThatDidNotCompleteOrBelongsToAnotherCustomerSavesNothing(): void
    {
        [$service, $payment, $user] = $this->flowRegistrationStarted();
        $this->http->queue(200, ['status' => '0', 'customerId' => 'cus_flow_1']);
        $this->assertSame('failed', $service->handleReturn($payment->transaction_id, ['token' => 'REGTOK'])->status);
        $this->assertSame([], service('paymentMethods')->forUser($user->id));

        [$service, $payment, $user] = $this->flowRegistrationStarted();
        $this->http->queue(200, ['status' => '1', 'customerId' => 'cus_de_otra_persona', 'creditCardType' => 'Visa', 'last4CardDigits' => '0366']);
        $this->assertSame('pending', $service->handleReturn($payment->transaction_id, ['token' => 'REGTOK'])->status, 'Un cliente que no creamos para este registro se ignora.');
        $this->assertSame([], service('paymentMethods')->forUser($user->id));
    }

    public function testFlowCardUpdateRegistersWithoutCharging(): void
    {
        [$service, $firstPayment, $user] = $this->flowRegistrationStarted();
        $this->http->queue(200, ['status' => '1', 'customerId' => 'cus_flow_1', 'creditCardType' => 'Visa', 'last4CardDigits' => '0366'])->queue(200, $this->flowStatus($firstPayment));
        $service->handleReturn($firstPayment->transaction_id, ['token' => 'REGTOK']);
        $sub = service('plans')->activeSubscription($user->id);

        $this->http->queue(200, ['customerId' => 'cus_flow_2'])->queue(200, ['url' => 'https://sandbox.flow.cl/app/customer/register', 'token' => 'REG2']);
        $update = $service->startCardUpdate($user, $sub, 'flow');
        $this->assertTrue($update['ok'], (string) ($update['error'] ?? ''));

        $before = count($this->http->calls);
        $this->http->queue(200, ['status' => '1', 'customerId' => 'cus_flow_2', 'creditCardType' => 'MasterCard', 'last4CardDigits' => '9999']);
        $this->assertSame('paid', $service->handleReturn($update['payment']->transaction_id, ['token' => 'REG2'])->status);

        $this->assertCount($before + 1, $this->http->calls, 'Solo se consultó el registro: no hay cobro.');
        $this->assertSame('9999', service('paymentMethods')->forUser($user->id)[0]['last4']);
    }

    public function testFlowChargesAStoredCustomerAndClassifiesTheAnswers(): void
    {
        $gateway = (new GatewayFactory($this->config(self::FLOW)))->make('flow');
        $payment = $this->fakePayment($this->makeUser(), 'YBR-9-20261005-1');

        $this->http->queue(200, $this->flowStatus($payment));
        $this->assertSame(['status' => 'paid', 'provider_reference' => '987', 'failure_reason' => null], $gateway->chargeStoredMethod('cus_1', $payment));

        $this->http->queue(200, $this->flowStatus($payment, 3));
        $this->assertSame('failed', $gateway->chargeStoredMethod('cus_1', $payment)['status']);

        $this->http->queue(200, $this->flowStatus($payment, 1));
        $this->assertSame('pending', $gateway->chargeStoredMethod('cus_1', $payment)['status'], 'Un cobro por confirmar no es un rechazo.');

        $this->http->queue(400, ['code' => 1620, 'message' => 'El cliente no tiene tarjeta registrada']);
        $noCard = $gateway->chargeStoredMethod('cus_1', $payment);
        $this->assertSame('failed', $noCard['status']);
        $this->assertStringContainsString('tarjeta', $noCard['failure_reason']);

        $this->http->queue(502, 'Bad Gateway');
        $this->expectException(\RuntimeException::class);
        $gateway->chargeStoredMethod('cus_1', $payment);
    }

    public function testFlowReconcilesAChargeByItsCommerceOrderAndUnregistersCards(): void
    {
        $gateway = (new GatewayFactory($this->config(self::FLOW)))->make('flow');
        $payment = $this->fakePayment($this->makeUser(), 'YBR-9-20261005-1');

        $this->http->queue(200, $this->flowStatus($payment));
        $this->assertSame('paid', $gateway->lookupCharge('YBR-9-20261005-1')['status']);
        $this->assertStringEndsWith('/api/payment/getStatusByCommerceId', $this->call(0)['url']);
        $this->assertSame('YBR-9-20261005-1', $this->flowParams(0)['commerceId']);

        $this->http->queue(404, ['code' => 108, 'message' => 'not found']);
        $this->assertSame('failed', $gateway->lookupCharge('YBR-9-20261005-1')['status']);

        $this->http->queue(200, ['customerId' => 'cus_1']);
        $gateway->removeStoredMethod('cus_1', 5);
        $this->assertStringEndsWith('/api/customer/unRegister', $this->call(2)['url']);
        $this->assertSame('cus_1', $this->flowParams(2)['customerId']);
    }

    // ---------------------------------------------------------------- Mercado Pago

    private function mpPayment(Payment $payment, string $status = 'approved', array $override = []): array
    {
        return $override + ['id' => 55501234, 'status' => $status, 'status_detail' => $status === 'rejected' ? 'cc_rejected_insufficient_amount' : 'accredited', 'external_reference' => $payment->transaction_id, 'transaction_amount' => 4990, 'currency_id' => 'CLP'];
    }

    public function testMercadoPagoCreatesAPreferenceWithOurReferenceAndPublicUrls(): void
    {
        $gateway = (new GatewayFactory($this->config(self::MP)))->make('mercadopago');
        $payment = $this->fakePayment($this->makeUser(), 'YB-261005-ABCDEF1234');
        $this->http->queue(201, ['id' => 'PREF-1', 'init_point' => 'https://www.mercadopago.cl/checkout/v1/redirect?pref_id=PREF-1', 'sandbox_init_point' => 'https://sandbox.mercadopago.cl/x']);

        $checkout = $gateway->createCheckout($payment, ['description' => 'Plan Plus (mensual)', 'email' => 'ana@example.test', 'return_url' => 'https://yobusco.cl/pagos/retorno/' . $payment->transaction_id, 'notify_url' => 'https://yobusco.cl/pagos/webhook/mercadopago']);

        $this->assertSame('https://www.mercadopago.cl/checkout/v1/redirect?pref_id=PREF-1', $checkout['redirect_url']);
        $this->assertSame('PREF-1', $checkout['provider_reference']);

        $call = $this->call(0);
        $this->assertSame('https://api.mercadopago.com/checkout/preferences', $call['url']);
        $this->assertSame('Bearer APP_USR-123456-token', $call['options']['headers']['Authorization']);

        $json = $call['options']['json'];
        $this->assertSame($payment->transaction_id, $json['external_reference']);
        $this->assertSame(['id' => $payment->transaction_id, 'title' => 'Plan Plus (mensual)', 'quantity' => 1, 'unit_price' => 4990, 'currency_id' => 'CLP'], $json['items'][0]);
        $this->assertSame('https://yobusco.cl/pagos/webhook/mercadopago', $json['notification_url']);
        $this->assertSame('approved', $json['auto_return']);
        $this->assertSame('ana@example.test', $json['payer']['email']);
        $this->assertSame($json['back_urls']['success'], $json['back_urls']['failure']);
    }

    public function testMercadoPagoOmitsWhatItRejectsOnNonPublicLocalAddresses(): void
    {
        $gateway = (new GatewayFactory($this->config(self::MP)))->make('mercadopago');
        $payment = $this->fakePayment($this->makeUser(), 'YB-261005-ABCDEF1234');
        $this->http->queue(201, ['id' => 'PREF-1', 'init_point' => 'https://www.mercadopago.cl/x']);

        $gateway->createCheckout($payment, ['return_url' => 'http://localhost:8090/pagos/retorno/x', 'notify_url' => 'http://localhost:8090/pagos/webhook/mercadopago']);

        $json = $this->call(0)['options']['json'];
        $this->assertArrayNotHasKey('auto_return', $json);
        $this->assertArrayNotHasKey('notification_url', $json);
    }

    public function testMercadoPagoTestCredentialsUseTheSandboxLink(): void
    {
        $gateway = (new GatewayFactory($this->config(['mercadopagoAccessToken' => 'TEST-123-abc'])))->make('mercadopago');
        $payment = $this->fakePayment($this->makeUser(), 'YB-261005-ABCDEF1234');
        $this->http->queue(201, ['id' => 'PREF-1', 'init_point' => 'https://www.mercadopago.cl/prod', 'sandbox_init_point' => 'https://sandbox.mercadopago.cl/test']);

        $this->assertSame('https://sandbox.mercadopago.cl/test', $gateway->createCheckout($payment, ['return_url' => 'https://x.example/r'])['redirect_url']);
    }

    public function testMercadoPagoWebhookQueriesThePaymentAndCreditsIt(): void
    {
        [$service, $payment, $user] = $this->started(self::MP, 'mercadopago', [[201, ['id' => 'PREF-1', 'init_point' => 'https://www.mercadopago.cl/x']]]);
        $this->http->queue(200, $this->mpPayment($payment));

        $result = $service->handleNotification('mercadopago', ['type' => 'payment', 'action' => 'payment.created', 'data' => ['id' => '55501234']]);

        $this->assertTrue($result['ok']);
        $this->assertSame('paid', $result['payment']->status);
        $this->assertSame('55501234', $result['payment']->provider_reference);
        $this->assertSame('plus', service('plans')->planFor($user->id)->code);
        $this->assertSame('https://api.mercadopago.com/v1/payments/55501234', $this->call(1)['url']);
    }

    public function testMercadoPagoNotificationsThatAreNotPaymentsAreAcknowledgedWithoutAction(): void
    {
        $service = $this->payments(self::MP);

        $result = $service->handleNotification('mercadopago', ['type' => 'merchant_order', 'data' => ['id' => '1']]);

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['ignored']);
        $this->assertSame([], $this->http->calls);
    }

    public function testMercadoPagoWebhookRejectsMalformedIdsBeforeCallingTheApi(): void
    {
        $service = $this->payments(self::MP);

        foreach (['../../x', '12 34', '', 'abc'] as $bad) {
            $this->assertFalse($service->handleNotification('mercadopago', ['type' => 'payment', 'data' => ['id' => $bad]])['ok'], "id «{$bad}»");
        }
        $this->assertSame([], $this->http->calls);
    }

    public function testMercadoPagoWebhookSignatureIsEnforcedWhenTheSecretIsConfigured(): void
    {
        $secret  = 'whsec-mp-secret';
        [$service, $payment] = $this->started(self::MP + ['mercadopagoWebhookSecret' => $secret], 'mercadopago', [[201, ['id' => 'PREF-1', 'init_point' => 'https://www.mercadopago.cl/x']]]);

        $ts        = '1742505638683';
        $requestId = 'req-abc-123';
        $good      = 'ts=' . $ts . ',v1=' . hash_hmac('sha256', "id:55501234;request-id:{$requestId};ts:{$ts};", $secret);
        $payload   = ['type' => 'payment', 'data' => ['id' => '55501234'], 'query' => ['data.id' => '55501234', 'type' => 'payment']];

        // Sin firma, con firma de otra clave o con otro id: se rechaza antes de consultar nada.
        $this->assertFalse($service->handleNotification('mercadopago', $payload)['ok']);
        $this->assertFalse($service->handleNotification('mercadopago', $payload, ['x-signature' => 'ts=' . $ts . ',v1=' . hash_hmac('sha256', "id:55501234;request-id:{$requestId};ts:{$ts};", 'otra-clave'), 'x-request-id' => $requestId])['ok']);
        $this->assertFalse($service->handleNotification('mercadopago', $payload, ['x-signature' => $good, 'x-request-id' => 'otro-request'])['ok']);
        $this->assertCount(1, $this->http->calls, 'Solo la llamada original de createCheckout: nada se consultó a Mercado Pago.');

        $this->http->queue(200, $this->mpPayment($payment));
        $ok = $service->handleNotification('mercadopago', $payload, ['X-Signature' => $good, 'X-Request-Id' => $requestId]);
        $this->assertTrue($ok['ok'], 'Con la firma correcta (y sin importar mayúsculas en las cabeceras) se procesa.');
        $this->assertSame('paid', $ok['payment']->status);
    }

    public function testMercadoPagoReturnQueriesThePaymentAndIgnoresAPaymentOfAnotherOperation(): void
    {
        [$service, $payment, $user] = $this->started(self::MP, 'mercadopago', [[201, ['id' => 'PREF-1', 'init_point' => 'https://www.mercadopago.cl/x']]]);

        // Alguien pega en la URL el payment_id de OTRA compra aprobada: su referencia externa no es la de este pago.
        $this->http->queue(200, $this->mpPayment($payment, 'approved', ['external_reference' => 'YB-OTRA-COMPRA']));
        $this->assertSame('pending', $service->handleReturn($payment->transaction_id, ['payment_id' => '999', 'status' => 'approved', 'external_reference' => $payment->transaction_id])->status);
        $this->assertSame('free', service('plans')->planFor($user->id)->code);

        $this->http->queue(200, $this->mpPayment($payment));
        $this->assertSame('paid', $service->handleReturn($payment->transaction_id, ['payment_id' => '55501234', 'status' => 'rejected'])->status, 'Manda lo que dice Mercado Pago, no el parámetro status de la URL.');
        $this->assertSame('plus', service('plans')->planFor($user->id)->code);
    }

    public function testMercadoPagoReturnWithoutAPaymentIdSearchesByReference(): void
    {
        [$service, $payment] = $this->started(self::MP, 'mercadopago', [[201, ['id' => 'PREF-1', 'init_point' => 'https://www.mercadopago.cl/x']]]);

        // Aún no hay pagos: sigue pendiente.
        $this->http->queue(200, ['results' => []]);
        $this->assertSame('pending', $service->handleReturn($payment->transaction_id, ['status' => 'null'])->status);

        $search = $this->call(1);
        $this->assertSame('https://api.mercadopago.com/v1/payments/search', $search['url']);
        $this->assertSame($payment->transaction_id, $search['options']['query']['external_reference']);

        // Hay un intento rechazado y uno aprobado: manda el aprobado.
        $this->http->queue(200, ['results' => [$this->mpPayment($payment, 'rejected', ['id' => 1]), $this->mpPayment($payment, 'approved', ['id' => 2])]]);
        $paid = $service->handleReturn($payment->transaction_id, []);
        $this->assertSame('paid', $paid->status);
        $this->assertSame('2', $paid->provider_reference);
    }

    public function testMercadoPagoStatusesMapToThePaymentStates(): void
    {
        $expected = ['approved' => 'paid', 'rejected' => 'failed', 'cancelled' => 'cancelled', 'refunded' => 'failed', 'charged_back' => 'failed', 'pending' => 'pending', 'in_process' => 'pending', 'authorized' => 'pending'];

        foreach ($expected as $mpStatus => $state) {
            [$service, $payment] = $this->started(self::MP, 'mercadopago', [[201, ['id' => 'PREF-' . $mpStatus, 'init_point' => 'https://www.mercadopago.cl/x']]]);
            $this->http->queue(200, $this->mpPayment($payment, $mpStatus));

            $this->assertSame($state, $service->handleReturn($payment->transaction_id, ['payment_id' => '55501234'])->status, "Estado de Mercado Pago «{$mpStatus}»");
        }
    }

    public function testMercadoPagoRejectionShowsTheReasonAndNonChileanPesosAreNeverCredited(): void
    {
        [$service, $payment] = $this->started(self::MP, 'mercadopago', [[201, ['id' => 'PREF-1', 'init_point' => 'https://www.mercadopago.cl/x']]]);
        $this->http->queue(200, $this->mpPayment($payment, 'rejected'));
        $rejected = $service->handleReturn($payment->transaction_id, ['payment_id' => '1']);
        $this->assertSame('failed', $rejected->status);
        $this->assertStringContainsString('cc_rejected_insufficient_amount', (string) $rejected->failure_reason);

        [$service, $payment, $user] = $this->started(self::MP, 'mercadopago', [[201, ['id' => 'PREF-2', 'init_point' => 'https://www.mercadopago.cl/x']]]);
        $this->http->queue(200, $this->mpPayment($payment, 'approved', ['currency_id' => 'USD']));
        $this->assertSame('failed', $service->handleReturn($payment->transaction_id, ['payment_id' => '2'])->status);
        $this->assertSame('free', service('plans')->planFor($user->id)->code);
    }

    public function testMercadoPagoAmountDifferentFromTheOneChargedIsNeverCredited(): void
    {
        [$service, $payment, $user] = $this->started(self::MP, 'mercadopago', [[201, ['id' => 'PREF-1', 'init_point' => 'https://www.mercadopago.cl/x']]]);
        $this->http->queue(200, $this->mpPayment($payment, 'approved', ['transaction_amount' => 10]));

        $this->assertSame('failed', $service->handleReturn($payment->transaction_id, ['payment_id' => '1'])->status);
        $this->assertSame('free', service('plans')->planFor($user->id)->code);
    }

    // ---------------------------------------------------------------- Compartidas

    public function testReturnForAProviderWithoutBrowserReturnLeavesThePaymentAlone(): void
    {
        // El sandbox no usa el retorno: el resultado llega por su propia pantalla.
        $service = new PaymentService(new GatewayFactory($this->config(['driver' => 'mock'])));
        $user    = $this->makeUser();
        $payment = $service->startPlanCheckout($user, $this->plus())['payment'];

        $this->assertSame('pending', $service->handleReturn($payment->transaction_id, ['status' => 'approved'])->status);
        $this->assertNull($service->handleReturn('YB-NO-EXISTE', []));
    }

    public function testReturnForAProviderThatLostItsCredentialsDoesNotBreak(): void
    {
        [$service, $payment] = $this->started(self::FLOW, 'flow', [[200, ['url' => 'https://sandbox.flow.cl/app/web/pay.php', 'token' => 'T']]]);

        $withoutCredentials = new PaymentService(new GatewayFactory($this->config()));

        $this->assertSame('pending', $withoutCredentials->handleReturn($payment->transaction_id, ['token' => 'T'])->status);
        $this->assertNotNull($service);
    }

    // ---------------------------------------------------------------- Ayudas de datos

    /** Un pago "suelto" (sin cobrar) para probar los adaptadores directamente. */
    private function fakePayment(User $user, string $transactionId): Payment
    {
        $id = model(\App\Models\PaymentModel::class)->insert([
            'transaction_id' => $transactionId, 'user_id' => $user->id, 'purpose' => 'subscription', 'plan_id' => $this->plus()->id, 'provider' => 'webpay',
            'amount' => 4990, 'currency' => 'CLP', 'status' => 'pending', 'metadata' => ['description' => 'Plan Plus'],
        ], true);

        return model(\App\Models\PaymentModel::class)->find($id);
    }
}
