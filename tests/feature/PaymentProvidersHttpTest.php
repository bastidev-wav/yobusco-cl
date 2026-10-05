<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\Payment;
use App\Entities\User;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\ContentSecurityPolicy;
use Config\Payments;
use Tests\Support\AppTestCase;
use Tests\Support\FakeHttpClient;

/**
 * El flujo de pago por HTTP con varias pasarelas: qué botones aparecen, el retorno desde el proveedor (sin sesión y sin
 * CSRF, como llega en la vida real), el formulario de Webpay, los webhooks y el estado en el panel de administración.
 */
final class PaymentProvidersHttpTest extends AppTestCase
{
    use FeatureTestTrait;

    private const CSRF = 'a9b8c7d6e5f40718293a4b5c6d7e8f90';

    private const WEBPAY   = ['webpayCommerceCode' => '597055555532', 'webpayApiKey' => 'WP-SECRET'];
    private const ONECLICK = ['webpayOneclickCommerceCode' => '597055555541', 'webpayOneclickApiKey' => 'OC-SECRET', 'webpayOneclickChildCode' => '597055555542'];
    private const FLOW     = ['flowApiKey' => 'FLOW-KEY', 'flowSecretKey' => 'FLOW-SECRET'];
    private const MP       = ['mercadopagoAccessToken' => 'APP_USR-123456-token'];

    /** @var array<string, mixed> */
    private array $originalConfig = [];

    private FakeHttpClient $http;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConfig = get_object_vars(config(Payments::class));
        $this->http           = new FakeHttpClient();
        Services::injectMock('curlrequest', $this->http);
    }

    protected function tearDown(): void
    {
        foreach ($this->originalConfig as $name => $value) {
            config(Payments::class)->{$name} = $value;
        }
        Services::reset();
        parent::tearDown();
    }

    /** @param array<string, mixed> $values */
    private function configure(array $values, string $driver = 'webpay,flow,mercadopago'): void
    {
        $config         = config(Payments::class);
        $config->driver = $driver;
        foreach (['webpayCommerceCode', 'webpayApiKey', 'webpayOneclickCommerceCode', 'webpayOneclickApiKey', 'webpayOneclickChildCode', 'flowApiKey', 'flowSecretKey', 'mercadopagoAccessToken', 'mercadopagoWebhookSecret'] as $name) {
            $config->{$name} = '';
        }
        foreach ($values as $name => $value) {
            $config->{$name} = $value;
        }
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

    private function location(TestResponse $response): string
    {
        return (string) $response->response()->getHeaderLine('Location');
    }

    // ---------------------------------------------------------------- Qué se ofrece

    public function testThePlansPageSaysPaymentsAreNotEnabledWhenNoProviderHasCredentials(): void
    {
        $this->configure([]);
        $this->session($this->makeUser());

        $html = $this->raw($this->get('/planes'));

        $this->assertStringContainsString('falta configurar un proveedor de pagos', $html);
    }

    public function testOnlyTheProvidersWithCredentialsAreOfferedAndTheOthersAreHidden(): void
    {
        $this->configure(self::FLOW + self::MP);
        $this->session($this->makeUser());

        $html = $this->raw($this->submit('/planes/plus/suscribir', ['cycle' => 'monthly']));

        $this->assertStringContainsString('¿Cómo quieres pagar?', $html);
        $this->assertStringContainsString('value="flow"', $html);
        $this->assertStringContainsString('value="mercadopago"', $html);
        $this->assertStringNotContainsString('value="webpay"', $html, 'Sin credenciales de Webpay, su botón no existe.');
        $this->assertStringContainsString('Plan Plus', $html);
        $this->assertStringContainsString('$4.990', $html);
        $this->assertSame([], $this->http->calls, 'Mostrar las opciones no llama a ningún proveedor.');
    }

    public function testAutoRenewalOnlyOffersTheProvidersThatCanSaveACard(): void
    {
        $this->configure(self::WEBPAY + self::FLOW + self::MP);   // Webpay sin Oneclick y Mercado Pago no guardan tarjeta
        $this->session($this->makeUser());

        $html = $this->raw($this->submit('/planes/plus/suscribir', ['cycle' => 'monthly', 'auto_renew' => '1']));

        // Un único proveedor posible: se va directo (sin pantalla de elección). Flow responde con el enlace de registro.
        $this->assertStringNotContainsString('¿Cómo quieres pagar?', $html);

        $this->configure(self::WEBPAY + self::ONECLICK + self::FLOW + self::MP);
        $this->session($this->makeUser());
        $html = $this->raw($this->submit('/planes/plus/suscribir', ['cycle' => 'monthly', 'auto_renew' => '1']));

        $this->assertStringContainsString('value="webpay"', $html);
        $this->assertStringContainsString('value="flow"', $html);
        $this->assertStringNotContainsString('value="mercadopago"', $html);
        $this->assertStringContainsString('renovar automáticamente', $html);
        $this->assertStringContainsString('name="auto_renew" value="1"', $html, 'La elección de renovar se conserva al elegir el proveedor.');
    }

    public function testASingleAvailableProviderIsUsedWithoutAskingAndTheClientIsSentThere(): void
    {
        $this->configure(self::FLOW);
        $this->http->queue(200, ['url' => 'https://sandbox.flow.cl/app/web/pay.php', 'token' => 'FLOWTOK', 'flowOrder' => 1]);
        $user = $this->makeUser();
        $this->session($user);

        $response = $this->submit('/planes/plus/suscribir', ['cycle' => 'monthly']);

        $this->assertTrue($response->isRedirect());
        $this->assertSame('https://sandbox.flow.cl/app/web/pay.php?token=FLOWTOK', $this->location($response));
        $this->assertSame('flow', db_connect()->table('payments')->where('user_id', $user->id)->get()->getRow()->provider);
    }

    public function testTheChosenProviderIsTheOneUsed(): void
    {
        $this->configure(self::FLOW + self::MP);
        $this->http->queue(201, ['id' => 'PREF-1', 'init_point' => 'https://www.mercadopago.cl/checkout/v1/redirect?pref_id=PREF-1']);
        $user = $this->makeUser();
        $this->session($user);

        $response = $this->submit('/planes/plus/suscribir', ['cycle' => 'monthly', 'provider' => 'mercadopago']);

        $this->assertSame('https://www.mercadopago.cl/checkout/v1/redirect?pref_id=PREF-1', $this->location($response));
        $this->assertSame('mercadopago', db_connect()->table('payments')->where('user_id', $user->id)->get()->getRow()->provider);
    }

    public function testAProviderThatIsNotAvailableCannotBeForcedByEditingTheForm(): void
    {
        $this->configure(self::FLOW);
        $user = $this->makeUser();
        $this->session($user);

        $response = $this->submit('/planes/plus/suscribir', ['cycle' => 'monthly', 'provider' => 'webpay']);

        $this->assertTrue($response->isRedirect());
        $this->assertStringContainsString('/planes', $this->location($response));
        $this->assertSame(0, db_connect()->table('payments')->where('user_id', $user->id)->countAllResults());
        $this->assertSame([], $this->http->calls);

        $this->session($user);
        $this->assertSame(302, $this->submit('/planes/plus/suscribir', ['cycle' => 'monthly', 'provider' => '<script>'])->response()->getStatusCode(), 'Un valor extraño es un rechazo normal, no un error del servidor.');
    }

    public function testWithNoProviderTheBuyButtonLeadsToAClearMessageNotToAnError(): void
    {
        $this->configure([]);
        $user = $this->makeUser();
        $this->session($user);

        $response = $this->submit('/planes/plus/suscribir', ['cycle' => 'monthly']);

        $this->assertTrue($response->isRedirect());
        $this->assertStringContainsString('/planes', $this->location($response));
        $this->assertSame(0, db_connect()->table('payments')->where('user_id', $user->id)->countAllResults());
        $this->assertSame([], $this->http->calls);
    }

    public function testCreditPackagesAlsoLetTheClientChooseTheProvider(): void
    {
        $this->configure(self::FLOW + self::MP);
        $user    = $this->makeUser();
        $package = db_connect()->table('credit_packages')->where('is_active', 1)->get()->getRowArray();
        $this->session($user);

        $html = $this->raw($this->submit('/cuenta/creditos/comprar/' . $package['id']));

        $this->assertStringContainsString('¿Cómo quieres pagar?', $html);
        $this->assertStringContainsString('Paquete de créditos', $html);
        $this->assertStringContainsString('value="flow"', $html);

        $this->http->queue(200, ['url' => 'https://sandbox.flow.cl/app/web/pay.php', 'token' => 'CRTOK', 'flowOrder' => 2]);
        $this->session($user);
        $response = $this->submit('/cuenta/creditos/comprar/' . $package['id'], ['provider' => 'flow']);
        $this->assertSame('https://sandbox.flow.cl/app/web/pay.php?token=CRTOK', $this->location($response));
    }

    // ---------------------------------------------------------------- Retorno del proveedor

    /** Un pago de plan iniciado con Flow, listo para recibir el retorno. */
    private function flowPayment(?User $user = null): Payment
    {
        $this->configure(self::FLOW);
        $this->http->queue(200, ['url' => 'https://sandbox.flow.cl/app/web/pay.php', 'token' => 'FLOWTOK', 'flowOrder' => 1]);

        return service('payments')->startPlanCheckout($user ?? $this->makeUser(), service('plans')->find('plus'), 'monthly', false, 'flow')['payment'];
    }

    private function flowApproved(Payment $payment): array
    {
        return ['flowOrder' => 987, 'commerceOrder' => $payment->transaction_id, 'status' => 2, 'currency' => 'CLP', 'amount' => '4990'];
    }

    public function testTheReturnFromTheProviderWorksWithoutASessionAndWithoutACsrfToken(): void
    {
        $payment = $this->flowPayment();
        $this->http->queue(200, $this->flowApproved($payment));
        $this->session(null);   // la cookie de sesión no viaja en un POST desde otro sitio

        // Flow vuelve por POST con el token, sin token CSRF.
        $response = $this->call('post', '/pagos/retorno/' . $payment->transaction_id, ['token' => 'FLOWTOK']);

        $this->assertTrue($response->isRedirect());
        $this->assertSame(site_url('pagos/resultado/' . $payment->transaction_id), $this->location($response));
        $this->assertSame('paid', service('payments')->find($payment->transaction_id)->status);
    }

    public function testTheReturnAlsoAcceptsGetParametersAsWebpayAndMercadoPagoSendThem(): void
    {
        $this->configure(self::WEBPAY);
        $this->http->queue(200, ['token' => 'TOK', 'url' => 'https://webpay3gint.transbank.cl/x']);
        $payment = service('payments')->startPlanCheckout($this->makeUser(), service('plans')->find('plus'), 'monthly', false, 'webpay')['payment'];
        $this->http->queue(200, ['buy_order' => $payment->transaction_id, 'amount' => 4990, 'status' => 'AUTHORIZED', 'response_code' => 0, 'authorization_code' => '1', 'card_detail' => ['card_number' => '6623']]);
        $this->session(null);

        $response = $this->call('get', '/pagos/retorno/' . $payment->transaction_id . '?token_ws=TOK');

        $this->assertTrue($response->isRedirect());
        $this->assertSame('paid', service('payments')->find($payment->transaction_id)->status);
    }

    public function testAnyoneOpeningTheReturnUrlCannotChangeAPaymentTheProviderDidNotConfirm(): void
    {
        $payment = $this->flowPayment();
        $this->session(null);

        $this->call('post', '/pagos/retorno/' . $payment->transaction_id, ['token' => 'TOKEN-INVENTADO', 'status' => 'paid', 'amount' => '4990']);
        $this->call('get', '/pagos/retorno/' . $payment->transaction_id . '?status=paid&collection_status=approved');

        $this->assertSame('pending', service('payments')->find($payment->transaction_id)->status);
        $this->assertSame([], array_slice($this->http->calls, 1), 'Ni siquiera se consultó al proveedor con un token que no es de este pago.');
    }

    public function testTheReturnForAnUnknownOrMalformedTransactionJustRedirects(): void
    {
        $this->session(null);

        $this->assertSame(302, $this->httpStatus('post', '/pagos/retorno/YB-NO-EXISTE-1234', ['token' => 'x']));
        $this->assertSame(302, $this->httpStatus('get', '/pagos/retorno/' . str_repeat('A', 60)), 'Un identificador fuera de formato ni siquiera se busca.');
        $this->assertSame([], $this->http->calls);
    }

    public function testTheResultPageNeedsLoginAndIsOnlyForTheOwner(): void
    {
        $owner    = $this->makeUser();
        $stranger = $this->makeUser();
        $payment  = $this->flowPayment($owner);

        $this->session(null);
        $anonymous = $this->get('/pagos/resultado/' . $payment->transaction_id);
        $this->assertTrue($anonymous->isRedirect());
        $this->assertStringContainsString('ingresar', $this->location($anonymous));

        $this->session($stranger);
        $this->assertSame(404, $this->httpStatus('get', '/pagos/resultado/' . $payment->transaction_id));

        $this->session($owner);
        $html = $this->raw($this->get('/pagos/resultado/' . $payment->transaction_id));
        $this->assertStringContainsString('Estamos confirmando tu pago', $html);
        $this->assertStringContainsString($payment->transaction_id, $html);
    }

    public function testTheResultPageShowsTheOutcomeAfterTheReturn(): void
    {
        $owner   = $this->makeUser();
        $payment = $this->flowPayment($owner);
        $this->http->queue(200, $this->flowApproved($payment));
        $this->session(null);
        $this->call('post', '/pagos/retorno/' . $payment->transaction_id, ['token' => 'FLOWTOK']);

        $this->session($owner);
        $html = $this->raw($this->get('/pagos/resultado/' . $payment->transaction_id));

        $this->assertStringContainsString('¡Pago recibido!', $html);
    }

    // ---------------------------------------------------------------- Formulario de Webpay Oneclick

    private function oneclickPayment(User $user): Payment
    {
        $this->configure(self::WEBPAY + self::ONECLICK);
        $this->http->queue(200, ['token' => 'INS-TOKEN', 'url_webpay' => 'https://webpay3gint.transbank.cl/webpayserver/bp_inscription.cgi']);

        return service('payments')->startPlanCheckout($user, service('plans')->find('plus'), 'monthly', true, 'webpay')['payment'];
    }

    public function testWebpayOneclickSendsTheClientToTransbankWithAnAutoSubmittedPostForm(): void
    {
        $user    = $this->makeUser();
        $payment = $this->oneclickPayment($user);
        $this->session($user);

        $html = $this->raw($this->get('/pagos/ir/' . $payment->transaction_id));

        $this->assertStringContainsString('action="https://webpay3gint.transbank.cl/webpayserver/bp_inscription.cgi"', $html);
        $this->assertStringContainsString('method="post"', $html);
        $this->assertStringContainsString('name="TBK_TOKEN" value="INS-TOKEN"', $html);
        $this->assertStringContainsString('data-autosubmit', $html);
        $this->assertStringContainsString('js/auto-submit.js', $html);
        preg_match('#<form[^>]*data-autosubmit.*?</form>#s', $html, $form);
        $this->assertNotEmpty($form);
        $this->assertStringNotContainsString('csrf', strtolower($form[0]), 'El formulario hacia Transbank no lleva nuestro token CSRF.');
    }

    public function testOnlyTheOwnerSeesTheTransbankFormAndOnlyWhileThePaymentIsPending(): void
    {
        $owner   = $this->makeUser();
        $payment = $this->oneclickPayment($owner);

        $this->session($this->makeUser());
        $this->assertSame(404, $this->httpStatus('get', '/pagos/ir/' . $payment->transaction_id));

        $this->session(null);
        $this->assertTrue($this->get('/pagos/ir/' . $payment->transaction_id)->isRedirect());

        service('payments')->settle($payment->transaction_id, 'cancelled');
        $this->session($owner);
        $response = $this->get('/pagos/ir/' . $payment->transaction_id);
        $this->assertSame(site_url('pagos/resultado/' . $payment->transaction_id), $this->location($response), 'Un pago ya cerrado no reenvía al proveedor.');
    }

    public function testStartingAnOneclickCheckoutSendsTheClientToTheFormPageNotDirectlyToTransbank(): void
    {
        $user = $this->makeUser();
        $this->configure(self::WEBPAY + self::ONECLICK);
        $this->http->queue(200, ['token' => 'INS-TOKEN', 'url_webpay' => 'https://webpay3gint.transbank.cl/webpayserver/bp_inscription.cgi']);
        $this->session($user);

        $response = $this->submit('/planes/plus/suscribir', ['cycle' => 'monthly', 'auto_renew' => '1', 'provider' => 'webpay']);

        $this->assertStringContainsString('/pagos/ir/', $this->location($response));
    }

    public function testTheContentSecurityPolicyAllowsTheTransbankFormOnlyWhenOneclickIsConfigured(): void
    {
        $this->configure(self::WEBPAY);
        $this->assertSame('self', (new ContentSecurityPolicy())->formAction);

        $this->configure(self::WEBPAY + self::ONECLICK);
        $this->assertSame(['self', 'https://webpay3gint.transbank.cl'], (new ContentSecurityPolicy())->formAction);

        config(Payments::class)->webpayEnvironment = 'production';
        $this->assertSame(['self', 'https://webpay3g.transbank.cl'], (new ContentSecurityPolicy())->formAction);
    }

    // ---------------------------------------------------------------- Webhooks

    public function testTheFlowWebhookAcceptsTheFormEncodedTokenWithoutCsrf(): void
    {
        $payment = $this->flowPayment();
        $this->http->queue(200, $this->flowApproved($payment));
        $this->session(null);

        $response = $this->call('post', '/pagos/webhook/flow', ['token' => 'FLOWTOK']);

        $this->assertSame(200, $response->response()->getStatusCode());
        $this->assertSame(['ok' => true], json_decode((string) $response->response()->getBody(), true));
        $this->assertSame('paid', service('payments')->find($payment->transaction_id)->status);
    }

    public function testTheMercadoPagoWebhookReadsTheIdFromTheUrlAndIgnoresOtherTopics(): void
    {
        $this->configure(self::MP);
        $this->http->queue(201, ['id' => 'PREF-1', 'init_point' => 'https://www.mercadopago.cl/x']);
        $payment = service('payments')->startPlanCheckout($this->makeUser(), service('plans')->find('plus'), 'monthly', false, 'mercadopago')['payment'];
        $this->session(null);

        $this->http->queue(200, ['id' => 55501234, 'status' => 'approved', 'external_reference' => $payment->transaction_id, 'transaction_amount' => 4990, 'currency_id' => 'CLP']);
        $response = $this->withBody((string) json_encode(['type' => 'payment', 'data' => ['id' => '55501234']]))->call('post', '/pagos/webhook/mercadopago?data.id=55501234&type=payment');

        $this->assertSame(200, $response->response()->getStatusCode());
        $this->assertSame('paid', service('payments')->find($payment->transaction_id)->status);

        $calls  = count($this->http->calls);
        $ignore = $this->withBody((string) json_encode(['type' => 'merchant_order', 'data' => ['id' => '1']]))->call('post', '/pagos/webhook/mercadopago?data.id=1&type=merchant_order');
        $this->assertSame(200, $ignore->response()->getStatusCode());
        $this->assertSame(['ok' => true, 'ignored' => true], json_decode((string) $ignore->response()->getBody(), true));
        $this->assertCount($calls, $this->http->calls);
    }

    public function testWebhooksOfUnknownOrUnconfiguredProvidersAreRejected(): void
    {
        $this->configure([]);
        $this->session(null);

        $this->assertSame(400, $this->httpStatus('post', '/pagos/webhook/flow', ['token' => 'x']));
        $this->assertSame(400, $this->httpStatus('post', '/pagos/webhook/inventado', ['x' => 'y']));
        $this->assertSame(404, $this->httpStatus('post', '/pagos/webhook/BAD_NAME', ['x' => 'y']));
        $this->assertSame(404, $this->httpStatus('get', '/pagos/webhook/flow'), 'Los webhooks solo se reciben por POST.');
    }

    // ---------------------------------------------------------------- Panel de administración

    public function testTheAdminPaymentsPageListsEachProviderAndWhatIsMissing(): void
    {
        $this->configure(self::FLOW);
        $admin = $this->makeUser([], 'ADMIN');
        $this->session($admin);

        $html = $this->raw($this->get('/admin/pagos'));

        $this->assertStringContainsString('Pasarelas de pago', $html);
        $this->assertStringContainsString('Visible para los clientes', $html);   // Flow
        $this->assertStringContainsString('Oculto: faltan credenciales', $html);   // Webpay y Mercado Pago
        $this->assertStringContainsString('payments.webpayCommerceCode', $html);
        $this->assertStringContainsString('payments.mercadopagoAccessToken', $html);
        $this->assertStringNotContainsString('FLOW-SECRET', $html, 'Las credenciales nunca se muestran.');
        $this->assertStringNotContainsString('FLOW-KEY', $html);
    }

    public function testTheAdminHealthCheckReflectsWhichProvidersAreOffered(): void
    {
        $this->configure(self::FLOW + self::MP);

        $this->assertSame(['flow', 'mercadopago'], array_column(service('payments')->providers(), 'code'));
        $this->assertTrue(service('payments')->isAvailable());

        $this->configure([]);
        $this->assertFalse(service('payments')->isAvailable());
    }
}
