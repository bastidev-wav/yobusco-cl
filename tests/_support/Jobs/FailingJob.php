<?php

declare(strict_types=1);

namespace Tests\Support\Jobs;

use App\Jobs\JobInterface;

/** Trabajo de prueba que siempre falla (para comprobar reintentos y estado final). */
final class FailingJob implements JobInterface
{
    public static int $attempts = 0;

    public function handle(array $payload): void
    {
        self::$attempts++;

        throw new \RuntimeException('Fallo simulado');
    }
}
