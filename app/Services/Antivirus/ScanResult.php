<?php

declare(strict_types=1);

namespace App\Services\Antivirus;

/**
 * Resultado de analizar un archivo: limpio, infectado (con el nombre de la firma) o error del analizador.
 */
final class ScanResult
{
    public const CLEAN    = 'clean';
    public const INFECTED = 'infected';
    public const ERROR    = 'error';
    public const SKIPPED  = 'skipped';

    private function __construct(
        public readonly string $status,
        public readonly ?string $signature = null,
        public readonly ?string $message = null,
    ) {
    }

    public static function clean(): self
    {
        return new self(self::CLEAN);
    }

    public static function infected(string $signature): self
    {
        return new self(self::INFECTED, $signature);
    }

    public static function error(string $message): self
    {
        return new self(self::ERROR, null, $message);
    }

    /** No hay analizador activo: el archivo no se analizó. */
    public static function skipped(): self
    {
        return new self(self::SKIPPED);
    }

    public function isClean(): bool
    {
        return $this->status === self::CLEAN;
    }

    public function isInfected(): bool
    {
        return $this->status === self::INFECTED;
    }

    public function isError(): bool
    {
        return $this->status === self::ERROR;
    }
}
