<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\JobInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Platform;
use Throwable;

/**
 * Cola de trabajos.
 *
 * - `sync`:     ejecuta el trabajo en el acto (desarrollo/tests). Los errores se registran
 *               en la tabla `jobs` como `failed` sin romper la petición del usuario.
 * - `database`: persiste el trabajo; un worker (`php spark queue:work`) lo procesa con
 *               reintentos. Es la base para migrar luego a Redis/SQS sin tocar los jobs.
 */
class QueueService
{
    public function __construct(private readonly ?Platform $config = null)
    {
    }

    /**
     * @param class-string<JobInterface> $jobClass
     * @param array<string, mixed>       $payload
     */
    public function dispatch(string $jobClass, array $payload = [], string $queue = 'default', int $delaySeconds = 0): int
    {
        $driver = $this->config()->queueDriver;
        $id     = $this->persist($jobClass, $payload, $queue, $delaySeconds);

        if ($driver === 'sync' && $delaySeconds === 0) {
            $this->process($this->find($id));
        }

        return $id;
    }

    /**
     * Procesa hasta `$max` trabajos disponibles. Devuelve cuántos ejecutó.
     */
    public function work(int $max = 50, ?string $queue = null): int
    {
        $done = 0;

        while ($done < $max) {
            $job = $this->reserve($queue);
            if ($job === null) {
                break;
            }

            $this->process($job);
            $done++;
        }

        return $done;
    }

    /** @return array<string, int> */
    public function stats(): array
    {
        $rows = $this->db()->table('jobs')->select('status, COUNT(*) AS total')->groupBy('status')->get()->getResultArray();

        return array_map('intval', array_column($rows, 'total', 'status'));
    }

    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $payload
     */
    private function persist(string $jobClass, array $payload, string $queue, int $delaySeconds): int
    {
        $this->db()->table('jobs')->insert([
            'queue'        => $queue,
            'job_class'    => $jobClass,
            'payload'      => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'attempts'     => 0,
            'max_attempts' => $this->config()->queueMaxAttempts,
            'status'       => 'pending',
            'available_at' => now_db($delaySeconds),
            'created_at'   => now_db(),
        ]);

        return (int) $this->db()->insertID();
    }

    /** @return array<string, mixed>|null */
    private function reserve(?string $queue): ?array
    {
        $builder = $this->db()->table('jobs')->where('status', 'pending')->where('available_at <=', now_db())->orderBy('id');
        if ($queue !== null) {
            $builder->where('queue', $queue);
        }

        $candidate = $builder->get(1)->getRowArray();
        if ($candidate === null) {
            return null;
        }

        // Reserva atómica: solo un worker logra pasar de pending -> running.
        $this->db()->table('jobs')->where(['id' => $candidate['id'], 'status' => 'pending'])
            ->update(['status' => 'running', 'reserved_at' => now_db()]);

        if ($this->db()->affectedRows() !== 1) {
            return $this->reserve($queue);
        }

        return $this->find((int) $candidate['id']);
    }

    /** @return array<string, mixed> */
    private function find(int $id): array
    {
        return $this->db()->table('jobs')->where('id', $id)->get()->getRowArray() ?? [];
    }

    /**
     * @param array<string, mixed> $job
     */
    private function process(array $job): void
    {
        if ($job === []) {
            return;
        }

        $attempts = (int) $job['attempts'] + 1;
        $this->db()->table('jobs')->where('id', $job['id'])->update(['status' => 'running', 'attempts' => $attempts, 'reserved_at' => now_db()]);

        try {
            $class = $job['job_class'];
            if (! class_exists($class) || ! is_subclass_of($class, JobInterface::class)) {
                throw new \RuntimeException("Job inválido: {$class}");
            }

            /** @var JobInterface $handler */
            $handler = new $class();
            $handler->handle(json_decode((string) $job['payload'], true) ?: []);

            $this->db()->table('jobs')->where('id', $job['id'])->update(['status' => 'done', 'finished_at' => now_db(), 'last_error' => null]);
        } catch (Throwable $e) {
            log_message('error', 'Job #' . $job['id'] . ' ' . $job['job_class'] . ' falló: ' . $e->getMessage());

            $retry = $attempts < (int) $job['max_attempts'] && $this->config()->queueDriver !== 'sync';
            $this->db()->table('jobs')->where('id', $job['id'])->update([
                'status'       => $retry ? 'pending' : 'failed',
                'available_at' => $retry ? now_db($this->config()->queueRetryDelaySec * $attempts) : $job['available_at'],
                'last_error'   => mb_substr($e->getMessage(), 0, 2000),
                'finished_at'  => $retry ? null : now_db(),
            ]);
        }
    }

    private function config(): Platform
    {
        return $this->config ?? config(Platform::class);
    }

    private function db(): BaseConnection
    {
        return Database::connect();
    }
}
