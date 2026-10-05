<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\QueueService;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Platform;
use Tests\Support\AppTestCase;
use Tests\Support\Jobs\FailingJob;
use Tests\Support\Jobs\RecordingJob;

/**
 * Cola de trabajos (sync y database, reintentos, retrasos) y tareas periódicas (`app:maintenance`).
 */
final class QueueAndCommandsTest extends AppTestCase
{
    use StreamFilterTrait;

    protected function setUp(): void
    {
        parent::setUp();

        RecordingJob::$handled = [];
        FailingJob::$attempts  = 0;
        $this->resetStreamFilterBuffer();   // el búfer de salida es estático: se comparte entre tests
    }

    private function queue(string $driver): QueueService
    {
        $config              = new Platform();
        $config->queueDriver = $driver;

        return new QueueService($config);
    }

    private function job(int $id): array
    {
        return db_connect()->table('jobs')->where('id', $id)->get()->getRowArray();
    }

    /** Ejecuta un comando spark como lo haría la consola (con sus opciones `--x valor`) y devuelve lo que imprimió. */
    private function spark(string $line): string
    {
        $original = $_SERVER['argv'] ?? [];

        $_SERVER['argv'] = ['spark', ...preg_split('/\s+/', trim($line))];
        $_SERVER['argc'] = count($_SERVER['argv']);
        CLI::init();   // CLI::getOption() lee las opciones de argv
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
    // ---------------------------------------------------------------- Cola

    public function testSyncDriverRunsTheJobImmediately(): void
    {
        $id = $this->queue('sync')->dispatch(RecordingJob::class, ['n' => 1]);

        $this->assertSame([['n' => 1]], RecordingJob::$handled);
        $this->assertSame('done', $this->job($id)['status']);
    }

    public function testDatabaseDriverLeavesTheJobPendingUntilAWorkerProcessesIt(): void
    {
        $queue = $this->queue('database');
        $id    = $queue->dispatch(RecordingJob::class, ['n' => 2]);

        $this->assertSame([], RecordingJob::$handled, 'Con el driver database el trabajo no corre al encolarse.');
        $this->assertSame('pending', $this->job($id)['status']);

        $this->assertSame(1, $queue->work());
        $this->assertSame([['n' => 2]], RecordingJob::$handled);
        $this->assertSame('done', $this->job($id)['status']);
        $this->assertSame(0, $queue->work(), 'Un trabajo terminado no se procesa dos veces.');
    }

    public function testDelayedJobsWaitForTheirTime(): void
    {
        $queue = $this->queue('database');
        $id    = $queue->dispatch(RecordingJob::class, ['n' => 3], 'default', 600);

        $this->assertSame(0, $queue->work());
        $this->assertSame('pending', $this->job($id)['status']);

        db_connect()->table('jobs')->where('id', $id)->update(['available_at' => now_db(-1)]);
        $this->assertSame(1, $queue->work());
    }

    public function testWorkersCanBeLimitedToOneNamedQueue(): void
    {
        $queue = $this->queue('database');
        $queue->dispatch(RecordingJob::class, ['q' => 'mail'], 'mail');
        $queue->dispatch(RecordingJob::class, ['q' => 'images'], 'images');

        $this->assertSame(1, $queue->work(50, 'mail'));
        $this->assertSame([['q' => 'mail']], RecordingJob::$handled);
        $this->assertSame(1, $queue->work(50, 'images'));
    }

    public function testFailingJobsAreRetriedAndEndAsFailedWithTheError(): void
    {
        $queue = $this->queue('database');
        $id    = $queue->dispatch(FailingJob::class);
        $max   = (int) $this->job($id)['max_attempts'];

        for ($i = 1; $i <= $max; $i++) {
            $this->assertSame(1, $queue->work(), "intento {$i}");
            $row = $this->job($id);

            if ($i < $max) {
                $this->assertSame('pending', $row['status'], 'Queda en espera para reintentar.');
                db_connect()->table('jobs')->where('id', $id)->update(['available_at' => now_db(-1)]);   // salta el retraso
            }
        }

        $row = $this->job($id);
        $this->assertSame('failed', $row['status']);
        $this->assertSame($max, (int) $row['attempts']);
        $this->assertStringContainsString('Fallo simulado', (string) $row['last_error']);
        $this->assertSame($max, FailingJob::$attempts);
        $this->assertSame(0, $queue->work(), 'Un trabajo fallido no se vuelve a ejecutar solo.');
    }

    public function testSyncDriverDoesNotRetryAndNeverBreaksTheCaller(): void
    {
        $id = $this->queue('sync')->dispatch(FailingJob::class);   // no lanza excepción hacia quien encola

        $this->assertSame('failed', $this->job($id)['status']);
        $this->assertSame(1, FailingJob::$attempts);
    }

    public function testUnknownJobClassesAreMarkedAsFailed(): void
    {
        $id = $this->queue('sync')->dispatch('App\\Jobs\\NoExiste');

        $row = $this->job($id);
        $this->assertSame('failed', $row['status']);
        $this->assertStringContainsString('Job inválido', (string) $row['last_error']);
    }

    public function testQueueStatsCountJobsByStatus(): void
    {
        $queue = $this->queue('database');
        $queue->dispatch(RecordingJob::class);
        $queue->dispatch(RecordingJob::class);
        $queue->work(1);

        $stats = $queue->stats();
        $this->assertSame(1, $stats['done'] ?? 0);
        $this->assertSame(1, $stats['pending'] ?? 0);
    }

    // ---------------------------------------------------------------- app:maintenance

    public function testMaintenanceExpiresDueListingsAndReportsEachTask(): void
    {
        $owner   = $this->makeUser();
        $due     = $this->makeListing($owner);
        $current = $this->makeListing($owner, ['title' => 'Otra publicación vigente de prueba']);
        db_connect()->table('listings')->where('id', $due->id)->update(['expires_at' => now_db(-60)]);

        $output = $this->spark('app:maintenance');

        $this->assertStringContainsString('Vencimientos', $output);
        $this->assertStringContainsString('Suscripciones', $output);
        $this->assertStringContainsString('Cuentas con eliminación programada', $output);
        $this->assertStringContainsString('Limpieza de datos temporales', $output);
        $this->assertSame('expired', service('listings')->find($due->id)->status);
        $this->assertSame('published', service('listings')->find($current->id)->status);
    }

    public function testMaintenanceCleanupRemovesOnlyOldTechnicalRecords(): void
    {
        $db = db_connect();
        $db->table('login_attempts')->insertBatch([
            ['identifier' => 'viejo@example.test', 'ip' => '10.0.0.1', 'success' => 0, 'created_at' => now_db(-40 * 86400)],
            ['identifier' => 'reciente@example.test', 'ip' => '10.0.0.2', 'success' => 0, 'created_at' => now_db(-60)],
        ]);
        $this->assertSame(2, $db->table('login_attempts')->countAllResults(), 'Preparación: dos intentos registrados.');

        $output = $this->spark('app:maintenance --only cleanup');

        $this->assertStringContainsString('Limpieza', $output);
        $this->assertStringNotContainsString('Vencimientos', $output, '--only ejecuta solo la tarea pedida.');
        $this->assertSame(1, $db->table('login_attempts')->countAllResults(), 'Se borra lo viejo y se conserva lo reciente.');
    }
}
