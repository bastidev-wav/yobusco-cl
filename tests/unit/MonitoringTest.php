<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\Monitoring\Scrubber;
use App\Libraries\Monitoring\SentryClient;
use App\Services\AlertService;
use App\Services\MailService;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Monitoring;
use Tests\Support\AppTestCase;
use Tests\Support\FakeHttpClient;

/**
 * Alertas de errores: depuración de datos personales, cliente de Sentry, deduplicación y límites, destinos (Sentry,
 * correo, webhook), integración con log_message() y comando de prueba.
 */
final class MonitoringTest extends AppTestCase
{
    use StreamFilterTrait;

    private const DSN = 'https://publickey123@o99.ingest.sentry.io/4501';

    /** @var array<string, mixed> */
    private array $original = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->original = get_object_vars(config(Monitoring::class));
        $this->resetStreamFilterBuffer();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        foreach ($this->original as $name => $value) {
            config(Monitoring::class)->{$name} = $value;
        }
        Services::reset();
    }

    private function http(): FakeHttpClient
    {
        $fake = new FakeHttpClient();
        Services::injectMock('curlrequest', $fake);

        return $fake;
    }

    private function alerts(): AlertService
    {
        return service('alerts');
    }

    private function sentry(): void
    {
        config(Monitoring::class)->sentryDsn = self::DSN;
    }

    // ---------------------------------------------------------------- Depuración de datos personales

    public function testScrubberRemovesPersonalDataAndSecrets(): void
    {
        $clean = Scrubber::clean(implode("\n", [
            'Falló el cobro de ana.perez@example.com (RUT 12.345.678-5, otro 9876543-K)',
            'Teléfono +56 9 8765 4321 y 912345678',
            'Tarjeta 4111 1111 1111 1111 / 5500-0000-0000-0004',
            'Authorization: Bearer abcdef1234567890abcdef',
            'GET /x?token=ABCDEF123456&password=hunter2secret',
            'api_key = "sk_live_1234567890"',
            'Hash 5d41402abc4b2a76b9719d911017c592a5d41402abc4b2a76b9719d911017c59',
            'Token de API ybk_0123456789abcdef0123456789abcdef0123456789abcdef y sk_live_ABCDEFGHIJKLMNOPQRSTUVWX',
        ]));

        foreach (['ana.perez', 'example.com', '12.345.678', '9876543', '8765 4321', '4111', '5500-0000', 'abcdef1234567890', 'hunter2secret', 'ABCDEF123456', 'sk_live_1234567890', '911017c59', 'ABCDEFGHIJKLMNOPQRSTUVWX', '0123456789abcdef0123456789abcdef'] as $secret) {
            $this->assertStringNotContainsString($secret, $clean, "No debe salir: {$secret}");
        }
        foreach (['[correo]', '[rut]', '[teléfono]', '[número]', '[token]', 'token=[oculto]', 'password=[oculto]', '[token]'] as $mark) {
            $this->assertStringContainsString($mark, $clean);
        }
        $this->assertStringContainsString('Falló el cobro de', $clean, 'El resto del mensaje se conserva.');
    }

    public function testScrubberKeepsOrdinaryErrorsReadableAndShortensServerPaths(): void
    {
        $text = 'Job #42 App\Jobs\SendEmailJob falló: Connection refused en ' . ROOTPATH . 'app/Services/MailService.php:120';

        $clean = Scrubber::clean($text);

        $this->assertStringContainsString('Job #42 App\Jobs\SendEmailJob falló: Connection refused', $clean);
        $this->assertStringNotContainsString(ROOTPATH, $clean);
        $this->assertStringContainsString('app/Services/MailService.php:120', $clean);
        $this->assertLessThan(6100, strlen(Scrubber::clean(str_repeat('x', 20000))), 'Se recorta lo larguísimo.');
    }

    // ---------------------------------------------------------------- Cliente de Sentry

    public function testSentryDsnIsParsedIntoTheEnvelopeEndpoint(): void
    {
        $this->assertSame('https://o99.ingest.sentry.io/api/4501/envelope/', (new SentryClient(self::DSN))->endpoint());
        $this->assertSame('http://errores.example.cl:9000/sentry/api/12/envelope/', (new SentryClient('http://k@errores.example.cl:9000/sentry/12'))->endpoint(), 'Servidor propio con puerto y prefijo (GlitchTip, Bugsink).');

        foreach (['', 'no es url', 'https://sin-clave.example.cl/5', 'https://k@host', 'ftp://k@host/5', 'https://@host/5'] as $bad) {
            try {
                new SentryClient($bad);
                $this->fail("DSN aceptado: {$bad}");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testAnErrorIsSentToSentryAsAScrubbedEnvelope(): void
    {
        $this->sentry();
        config(Monitoring::class)->release     = 'abc1234';
        config(Monitoring::class)->environment = 'produccion';
        $http                                  = $this->http()->queue(200, '{}');

        $this->alerts()->capture('error', 'Pago #88 falló para ana@example.com: timeout');

        $this->assertCount(1, $http->calls);
        $call = $http->calls[0];
        $this->assertSame('POST', $call['method']);
        $this->assertSame('https://o99.ingest.sentry.io/api/4501/envelope/', $call['url']);
        $this->assertSame('application/x-sentry-envelope', $call['options']['headers']['Content-Type']);
        $this->assertStringContainsString('sentry_key=publickey123', $call['options']['headers']['X-Sentry-Auth']);

        [$header, $item, $payload] = explode("\n", rtrim($call['options']['body'], "\n"));
        $event                     = json_decode($payload, true);
        $this->assertSame(self::DSN, json_decode($header, true)['dsn']);
        $this->assertSame('event', json_decode($item, true)['type']);
        $this->assertSame($event['event_id'], json_decode($header, true)['event_id']);
        $this->assertSame('error', $event['level']);
        $this->assertSame('abc1234', $event['release']);
        $this->assertSame('produccion', $event['environment']);
        $this->assertSame('Pago #88 falló para [correo]: timeout', $event['message']['formatted'], 'El correo no sale del servidor.');
        $this->assertSame(['Pago ## falló para [correo]: timeout'], $event['fingerprint'], 'El número del pago no separa los grupos.');
        $this->assertArrayNotHasKey('user', $event);
        $this->assertArrayNotHasKey('request', $event, 'Sin petición web (consola): no hay URL.');
        $this->assertStringNotContainsString('ana@example.com', $call['options']['body']);
    }

    public function testCriticalErrorsAreFatalInSentry(): void
    {
        $this->sentry();
        $http = $this->http()->queue(200, '{}');

        $this->alerts()->capture('critical', 'Excepción no controlada');

        $payload = json_decode(explode("\n", rtrim($http->calls[0]['options']['body'], "\n"))[2], true);
        $this->assertSame('fatal', $payload['level']);
    }

    // ---------------------------------------------------------------- Integración con el registro de errores

    public function testLogMessageErrorsBecomeAlertsButOtherLevelsDoNot(): void
    {
        $this->sentry();
        $http = $this->http()->queue(200, '{}')->queue(200, '{}');

        log_message('info', 'Algo normal');
        log_message('warning', 'Algo dudoso');
        $this->assertCount(0, $http->calls, 'Solo error, critical, alert y emergency alertan.');

        log_message('error', 'Falló el envío del correo a {destino}', ['destino' => 'maria@example.com']);
        $this->assertCount(1, $http->calls);
        $this->assertStringContainsString('[correo]', $http->calls[0]['options']['body']);

        log_message('critical', 'Excepción grave en el módulo X');
        $this->assertCount(2, $http->calls);
    }

    public function testNothingIsSentWhenNoDestinationIsConfigured(): void
    {
        $http = $this->http();

        $this->assertFalse($this->alerts()->enabled());
        log_message('error', 'Un error cualquiera');
        log_message('critical', 'Otro error');

        $this->assertSame([], $http->calls);
    }

    public function testMinLevelCriticalIgnoresPlainErrors(): void
    {
        $this->sentry();
        config(Monitoring::class)->minLevel = 'critical';
        $http                               = $this->http()->queue(200, '{}');

        $this->alerts()->capture('error', 'Error común');
        $this->assertCount(0, $http->calls);

        $this->alerts()->capture('critical', 'Error grave');
        $this->assertCount(1, $http->calls);
    }

    public function testIgnoredTextsNeverAlert(): void
    {
        $this->sentry();
        config(Monitoring::class)->ignore = 'Health check|rastreador';
        $http                              = $this->http()->queue(200, '{}');

        $this->alerts()->capture('error', 'Health check falló: algo');
        $this->alerts()->capture('error', 'Visita de un Rastreador desconocido');
        $this->assertCount(0, $http->calls);

        $this->alerts()->capture('error', 'Un error de verdad');
        $this->assertCount(1, $http->calls);
    }

    // ---------------------------------------------------------------- Deduplicación y límites

    public function testTheSameAlertIsNotRepeatedAndTheRepetitionsAreReportedLater(): void
    {
        $this->sentry();
        $http = $this->http()->queue(200, '{}')->queue(200, '{}')->queue(200, '{}');

        $this->alerts()->capture('error', 'Job #1 SendEmailJob falló: SMTP caído');
        $this->alerts()->capture('error', 'Job #2 SendEmailJob falló: SMTP caído');   // solo cambia el número
        $this->alerts()->capture('error', 'Job #3 SendEmailJob falló: SMTP caído');
        $this->assertCount(1, $http->calls, 'Los errores que solo difieren en números son el mismo problema.');

        $this->alerts()->capture('error', 'Otro problema distinto');
        $this->assertCount(2, $http->calls);

        // Pasada la ventana, el siguiente aviso cuenta lo que se suprimió.
        cache()->save('alerts_fp_' . substr(sha1($this->alerts()->fingerprint('Job #9 SendEmailJob falló: SMTP caído')), 0, 24), time() - 1, 60);
        $this->alerts()->capture('error', 'Job #4 SendEmailJob falló: SMTP caído');

        $this->assertCount(3, $http->calls);
        $this->assertStringContainsString('(+2 repeticiones desde el último aviso)', $http->calls[2]['options']['body']);
    }

    public function testThereIsAnHourlyCapAcrossAllAlerts(): void
    {
        $this->sentry();
        config(Monitoring::class)->maxPerHour = 3;
        $http                                 = $this->http();
        for ($i = 0; $i < 6; $i++) {
            $http->queue(200, '{}');
        }

        foreach (['uno', 'dos', 'tres', 'cuatro', 'cinco'] as $name) {
            $this->alerts()->capture('error', "Error distinto {$name}");
        }

        $this->assertCount(3, $http->calls, 'Una avalancha no inunda el correo ni la cuota de Sentry.');
    }

    // ---------------------------------------------------------------- Destinos y robustez

    public function testEmailAlertsGoToEveryRecipient(): void
    {
        config(Monitoring::class)->alertEmail = 'ops@example.com, dev@example.com';
        config(Monitoring::class)->environment = 'produccion';

        $this->alerts()->capture('critical', 'La base de datos no responde');

        $this->assertCount(2, MailService::$sent);
        $this->assertSame(['ops@example.com', 'dev@example.com'], array_column(MailService::$sent, 'to'));
        $this->assertSame('ops_alert', MailService::$sent[0]['template']);
        $this->assertSame('[YoBusco · produccion] CRITICAL: La base de datos no responde', MailService::$sent[0]['subject']);
    }

    public function testWebhookAlertsUseASlackAndDiscordCompatiblePayload(): void
    {
        config(Monitoring::class)->alertWebhook = 'https://hooks.example.com/services/T000/B000/XXXX';
        $http                                   = $this->http()->queue(204, '');

        $results = $this->alerts()->notify('Prueba', 'Cuerpo del aviso');

        $this->assertSame(['webhook' => 'ok'], $results);
        $payload = json_decode($http->calls[0]['options']['body'], true);
        $this->assertSame($payload['text'], $payload['content']);
        $this->assertStringContainsString('Prueba', $payload['text']);
        $this->assertStringContainsString('Cuerpo del aviso', $payload['text']);
    }

    public function testInsecureOrFailingWebhooksAreReportedNotRaised(): void
    {
        $config               = config(Monitoring::class);
        $config->alertWebhook = 'http://inseguro.example.com/hook';
        $http                 = $this->http();
        $this->assertStringContainsString('https://', $this->alerts()->notify('x', 'y')['webhook']);
        $this->assertSame([], $http->calls, 'Un webhook sin https:// no recibe nada.');

        $config->alertWebhook = 'https://hooks.example.com/x';
        $http->queue(500, 'error');
        $this->assertSame('HTTP 500', $this->alerts()->notify('x', 'y')['webhook']);
    }

    public function testADestinationThatFailsDoesNotStopTheOthersNorBreakTheRequest(): void
    {
        $this->sentry();
        config(Monitoring::class)->alertWebhook = 'https://hooks.example.com/x';
        $http                                   = $this->http()->queue(500, 'sentry caído')->queue(200, 'ok');

        $this->alerts()->capture('error', 'Algo falló');   // no lanza

        $this->assertCount(2, $http->calls, 'Sentry falló, pero el webhook igual recibió la alerta.');
    }

    public function testAnUnreachableDestinationNeverRaisesNorLoops(): void
    {
        $this->sentry();
        $calls = 0;
        Services::injectMock('curlrequest', new class ($calls) {
            public function __construct(private int &$calls)
            {
            }

            public function post(string $url, array $options = []): object
            {
                $this->calls++;
                log_message('error', 'Este error ocurre mientras se envía una alerta');

                throw new \RuntimeException('Connection timed out');
            }
        });

        $this->alerts()->capture('error', 'Error original');

        $this->assertSame(1, $calls, 'Un error generado al alertar no dispara otra alerta (sin bucles).');
    }

    // ---------------------------------------------------------------- app:alert-test

    private function spark(string $line): string
    {
        $original        = $_SERVER['argv'] ?? [];
        $_SERVER['argv'] = ['spark', ...preg_split('/\s+/', trim($line))];
        $_SERVER['argc'] = count($_SERVER['argv']);
        CLI::init();
        $this->resetStreamFilterBuffer();

        try {
            command($line);

            return $this->getStreamFilterBuffer();
        } finally {
            $_SERVER['argv'] = $original;
            $_SERVER['argc'] = count($original);
            CLI::init();
        }
    }

    public function testTheAlertTestCommandReportsEachDestination(): void
    {
        $this->assertStringContainsString('No hay destinos configurados', $this->spark('app:alert-test'));

        $this->sentry();
        config(Monitoring::class)->alertWebhook = 'https://hooks.example.com/x';
        $this->http()->queue(200, '{}')->queue(404, 'no existe');

        $out = $this->spark('app:alert-test');

        $this->assertStringContainsString('sentry: enviada', $out);
        $this->assertStringContainsString('webhook: HTTP 404', $out);
    }
}
