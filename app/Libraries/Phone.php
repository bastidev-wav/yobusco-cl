<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Normalización de teléfonos chilenos a formato E.164 (+56XXXXXXXXX).
 */
final class Phone
{
    /** Devuelve `+569XXXXXXXX` / `+562XXXXXXXX` o null si no es un número chileno válido. */
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '56') && strlen($digits) === 11) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) !== 9 || ! preg_match('/^[2-9]\d{8}$/', $digits)) {
            return null;
        }

        return '+56' . $digits;
    }

    public static function isValid(?string $phone): bool
    {
        return self::normalize($phone) !== null;
    }

    public static function isMobile(?string $phone): bool
    {
        $normalized = self::normalize($phone);

        return $normalized !== null && $normalized[3] === '9';
    }

    /** `+56 9 1234 5678` */
    public static function format(?string $phone): string
    {
        $normalized = self::normalize($phone);

        if ($normalized === null) {
            return (string) $phone;
        }

        $n = substr($normalized, 3);

        return '+56 ' . $n[0] . ' ' . substr($n, 1, 4) . ' ' . substr($n, 5, 4);
    }

    /** `+56 9 •••• 5678` — para mostrar sin revelar el número completo. */
    public static function mask(?string $phone): string
    {
        $normalized = self::normalize($phone);

        if ($normalized === null) {
            return '';
        }

        $n = substr($normalized, 3);

        return '+56 ' . $n[0] . ' •••• ' . substr($n, 5, 4);
    }
}
