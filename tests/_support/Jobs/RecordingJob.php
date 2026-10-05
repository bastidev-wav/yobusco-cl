<?php

declare(strict_types=1);

namespace Tests\Support\Jobs;

use App\Jobs\JobInterface;

/** Trabajo de prueba: guarda cada carga útil recibida para poder comprobar que se ejecutó. */
final class RecordingJob implements JobInterface
{
    /** @var list<array<string, mixed>> */
    public static array $handled = [];

    public function handle(array $payload): void
    {
        self::$handled[] = $payload;
    }
}
