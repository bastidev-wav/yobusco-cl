<?php

declare(strict_types=1);

namespace App\Services\Moderation\Image;

use App\Enums\ModerationVerdict;

/**
 * Resultado de analizar una imagen: veredicto, riesgo (0-100) y banderas explicativas.
 */
final class ImageModerationResult
{
    /**
     * @param list<array{code: string, label: string, detail?: string}> $flags
     */
    public function __construct(
        public readonly ModerationVerdict $verdict,
        public readonly float $score = 0.0,
        public readonly array $flags = [],
        public readonly string $provider = 'unknown',
    ) {
    }

    public static function safe(string $provider, float $score = 0.0): self
    {
        return new self(ModerationVerdict::SAFE, $score, [], $provider);
    }

    /**
     * Combina resultados: gana el veredicto más severo, el mayor riesgo y todas las banderas.
     *
     * @param list<self> $results
     */
    public static function combine(array $results): self
    {
        if ($results === []) {
            return new self(ModerationVerdict::MANUAL_REVIEW, 50, [['code' => 'no_provider', 'label' => 'No hay proveedores de moderación configurados']], 'none');
        }

        $verdict  = ModerationVerdict::SAFE;
        $score    = 0.0;
        $flags    = [];
        $providers = [];

        foreach ($results as $result) {
            $verdict     = $verdict->worst($result->verdict);
            $score       = max($score, $result->score);
            $providers[] = $result->provider;
            foreach ($result->flags as $flag) {
                $flags[] = $flag + ['provider' => $result->provider];
            }
        }

        return new self($verdict, $score, $flags, implode('+', array_unique($providers)));
    }

    public function isSafe(): bool
    {
        return $this->verdict === ModerationVerdict::SAFE;
    }
}
