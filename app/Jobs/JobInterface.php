<?php

declare(strict_types=1);

namespace App\Jobs;

/**
 * Contrato de un trabajo en cola. La carga útil debe ser serializable a JSON.
 */
interface JobInterface
{
    /**
     * @param array<string, mixed> $payload
     */
    public function handle(array $payload): void;
}
