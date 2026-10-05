<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Respuesta de un modelo: el texto y cuánto se consumió.
 */
final class AiCompletion
{
    public function __construct(
        public readonly string $text,
        public readonly string $model,
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
    ) {
    }
}
