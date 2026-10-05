<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Interpretación de montos escritos por personas en formato chileno
 * ("$1.500.000", "1.500.000", "3.500,5", "600000").
 */
final class MoneyInput
{
    /**
     * @return float|null|false null = vacío, false = inválido
     */
    public static function parse(mixed $value, float $max = 1_000_000_000_000): float|false|null
    {
        if ($value === null) {
            return null;
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        $raw = preg_replace('/[\s$]|clp|uf|usd/i', '', $raw) ?? $raw;

        // "1.500.000" (miles con punto) | "1.500.000,50" | "1500.5" (decimal con punto, ≤2 decimales) | "1500,5"
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $raw)) {
            $raw = str_replace(['.', ','], ['', '.'], $raw);
        } elseif (str_contains($raw, ',')) {
            $raw = str_replace(',', '.', str_replace('.', '', $raw));
        }

        if (! is_numeric($raw)) {
            return false;
        }

        $number = (float) $raw;

        return ($number >= 0 && $number <= $max) ? $number : false;
    }
}
