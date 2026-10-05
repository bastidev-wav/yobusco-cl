<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Commands\HealthCheck;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Monitoring;
use Config\Platform;
use Config\Storage;
use Tests\Support\AppTestCase;
use Tests\Support\FakeHttpClient;
use Tests\Support\FakeS3Client;

/**
 * app:health-check: cada revisión (base de datos, cola, mantención, pagos, almacenamiento, disco), el código de salida
 * y las alertas con --notify (aviso al aparecer, repetición espaciada, aviso de recuperación).
 */
final class HealthCheckTest extends AppTestCase
{
    use StreamFilterTrait;

    /** @var array<string, mixed> */
    private array $monitoring = [];
    /** @var array<string, mixed> */
    private array $platform = [];
    /** @var array<string, mixed> */
    private array $storage = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->monitoring = get_object_vars(config(Monitoring::class));
        $this->platform   = get_object_vars(config(Platform::class));
        $this->storage    = get_object_vars(config(Storage::class));
        $this->resetStreamFilterBuffer();

        cache()->save('maintenance_last_run', time() - 60, 3600);   // la mantención corrió hace un minuto
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        foreach ([Monitoring::class => $this->monitoring, Platform::class => $this->platform, Storage::class => $this->storage] as $class => $values) {
            foreach ($values as $name => $value) {
                config($class)->{$name} = $value;
            }
        }
        Services::reset();
    }

    /** @return array{0: int, 1: string} código de salida y lo que imprimió */
    private function check(string $options = ''): array
    {
        $original        = $_SERVER['argv'] ?? [];
        $_SERVER['argv'] = ['spark', 'app:health-check', ...array_filter(preg_split('/\s+/', trim($options)))];
        $_SERVER['argc'] = count($_SERVER['argv']);
        CLI::init();
        $this->resetStreamFilterBuffer();

        try {
            $code = (new HealthCheck(Services::logger(), Services::commands()))->run([]);

            return [$code, $this->getStreamFilterBuffer()];
        } finally {
            $_SERVER['argv'] = $original;
            $_SERVER['argc'] = count($original);
            CLI::init();
        }
    }

    private function insertJob(string $status, string $availableAt, ?string $finishedAt = null): void
    {
        db_connect()->table('jobs')->insert([
            'queue' => 'default', 'job_class' => 'App\Jobs\SendEmailJob', 'payload' => '{}', 'status' => $status,
            'available_at' => $availableAt, 'finished_at' => $finishedAt, 'created_at' => $availableAt,
        ]);
    }

    public function testEverythingHealthyExitsZero(): void
    {
        [$code, $out] = $this->check();

        $this->assertSame(0, $code, $out);
        foreach (['base de datos', 'cola', 'mantención', 'pagos', 'almacenamiento', 'disco'] as $name) {
            $this->assertStringContainsString($name, $out);
        }
        $this->assertStringNotContainsString('✘', $out);
        $this->assertStringNotContainsString('▲', $out);
    }

    public function testJsonOutputIsMachineReadable(): void
    {
        [$code, $out] = $this->check('--json');

        $json = json_decode(trim(preg_replace('/\e\[[\d;]*m/', '', $out)), true);
        $this->assertSame(0, $code);
        $this->assertSame('ok', $json['status']);
        $this->assertSame('ok', $json['checks']['base de datos']['status']);
        $this->assertArrayHasKey('almacenamiento', $json['checks']);
    }

    public function testAStoppedQueueWorkerIsAFailure(): void
    {
        config(Platform::class)->queueDriver = 'database';
        $this->insertJob('pending', date('Y-m-d H:i:s', time() - 3600));

        [$code, $out] = $this->check();

        $this->assertSame(2, $code);
        $this->assertStringContainsString('queue:work', $out);
    }

    public function testRecentFailedJobsAreAWarningAndTheQueueIsOtherwiseFine(): void
    {
        config(Platform::class)->queueDriver = 'database';
        $this->insertJob('pending', date('Y-m-d H:i:s'));   // recién encolado: normal
        $this->insertJob('failed', date('Y-m-d H:i:s', time() - 7200), date('Y-m-d H:i:s', time() - 3600));

        [$code, $out] = $this->check();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('1 trabajos fallaron', $out);
    }

    public function testMaintenanceCronThatStoppedRunningIsAFailure(): void
    {
        cache()->save('maintenance_last_run', time() - 3 * 3600, 3600);
        [$code, $out] = $this->check();
        $this->assertSame(2, $code);
        $this->assertStringContainsString('la última mantención fue hace 180 min', $out);

        cache()->delete('maintenance_last_run');
        [$code, $out] = $this->check();
        $this->assertSame(1, $code, 'Sin registro todavía: aviso, no fallo.');
        $this->assertStringContainsString('sin registro de ejecución', $out);
    }

    public function testStuckPaymentsAreAWarning(): void
    {
        $user = $this->makeUser();
        db_connect()->table('payments')->insert([
            'transaction_id' => 'YB-HC-1', 'user_id' => $user->id, 'purpose' => 'subscription', 'provider' => 'mock', 'amount' => 9990, 'currency' => 'CLP',
            'status' => 'pending', 'created_at' => date('Y-m-d H:i:s', time() - 7200), 'updated_at' => date('Y-m-d H:i:s', time() - 7200),
        ]);

        [$code, $out] = $this->check();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('1 pagos pendientes hace más de 60 min', $out);
    }

    public function testAnUnavailableStorageDiskIsAFailure(): void
    {
        $fake = new FakeS3Client();
        Services::injectMock('curlrequest', $fake);
        config(Platform::class)->storageDisk = 's3';
        $storage                             = config(Storage::class);
        $storage->s3Bucket                   = 'yobusco-test';
        $storage->s3AccessKey                = 'AKIATESTKEY';
        $storage->s3SecretKey                = 'secreto-de-prueba';

        [$code] = $this->check();
        $this->assertSame(0, $code, 'S3 sano: escribe, lee y borra.');
        $this->assertSame([], $fake->keys());

        $fake->failWith = 503;
        [$code, $out]   = $this->check();
        $this->assertSame(2, $code);
        $this->assertStringContainsString('disco s3', $out);
        $this->assertStringContainsString('HTTP 503', $out);
    }

    public function testNotifyAlertsOnceWhileTheProblemLastsAndWhenItIsFixed(): void
    {
        config(Monitoring::class)->alertWebhook = 'https://hooks.example.com/x';
        $http                                   = new FakeHttpClient();
        Services::injectMock('curlrequest', $http);
        foreach (range(1, 6) as $ignored) {
            $http->queue(200, 'ok');
        }
        $texts = static fn (): array => array_map(static fn (array $c): string => json_decode($c['options']['body'], true)['text'], $http->calls);

        // Todo bien: no se avisa nada.
        $this->check('--notify');
        $this->assertCount(0, $http->calls);

        // Aparece un problema: un aviso con el detalle.
        cache()->delete('maintenance_last_run');
        $this->check('--notify');
        $this->assertCount(1, $http->calls);
        $this->assertStringContainsString('Salud del sistema: hay avisos', $texts()[0]);
        $this->assertStringContainsString('mantención', $texts()[0]);

        // Mientras siga igual no se repite (aún no pasa el intervalo).
        $this->check('--notify');
        $this->check('--notify');
        $this->assertCount(1, $http->calls);

        // El problema cambia (ahora también hay un fallo): se avisa de nuevo, como crítico.
        config(Platform::class)->queueDriver = 'database';
        $this->insertJob('pending', date('Y-m-d H:i:s', time() - 3600));
        $this->check('--notify');
        $this->assertCount(2, $http->calls);
        $this->assertStringContainsString('hay fallos', $texts()[1]);

        // Pasado el intervalo, un problema persistente se recuerda.
        cache()->save('health_alert_state', ['names' => ['cola', 'mantención'], 'at' => time() - 2 * 3600], 3600);
        $this->check('--notify');
        $this->assertCount(3, $http->calls);

        // Se arregla todo: un solo aviso de recuperación.
        db_connect()->table('jobs')->emptyTable();
        cache()->save('maintenance_last_run', time(), 3600);
        $this->check('--notify');
        $this->check('--notify');
        $this->assertCount(4, $http->calls);
        $this->assertStringContainsString('recuperada', $texts()[3]);
    }

    public function testNotifyWithoutDestinationsExplainsWhatIsMissing(): void
    {
        cache()->delete('maintenance_last_run');

        [, $out] = $this->check('--notify');

        $this->assertStringContainsString('no hay destinos de alerta configurados', $out);
    }
}
