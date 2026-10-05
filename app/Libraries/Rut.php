<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Utilidades para el RUT/RUN chileno: limpieza, dígito verificador (módulo 11),
 * validación, normalización, formato y enmascaramiento.
 *
 * Forma canónica ("normalizada"): cuerpo sin puntos + guion + DV en mayúscula
 * (ej. `12345678-5`). Es la que se usa para cifrar y calcular el hash anti-duplicados.
 */
final class Rut
{
    private const MIN_BODY = 1_000_000;
    private const MAX_BODY = 99_999_999;

    /** Quita puntos, guiones, espacios y deja la K en mayúscula. */
    public static function clean(string $rut): string
    {
        $rut = preg_replace('/[^0-9kK]/', '', $rut) ?? '';

        return strtoupper($rut);
    }

    /** Calcula el dígito verificador (0-9 o K) de un cuerpo numérico. */
    public static function dv(int|string $body): string
    {
        $digits = strrev((string) (int) $body);
        $sum    = 0;
        $factor = 2;

        for ($i = 0, $len = strlen($digits); $i < $len; $i++) {
            $sum += (int) $digits[$i] * $factor;
            $factor = $factor === 7 ? 2 : $factor + 1;
        }

        $rest = 11 - ($sum % 11);

        return match ($rest) {
            11      => '0',
            10      => 'K',
            default => (string) $rest,
        };
    }

    public static function isValid(?string $rut): bool
    {
        if ($rut === null) {
            return false;
        }

        // Solo se aceptan los formatos habituales (con o sin puntos/guion/espacios). Cualquier otro carácter
        // (letras, comillas, símbolos) invalida la entrada: no se "limpia" texto basura hasta que parezca un RUT.
        if (! preg_match('/^\s*\d{1,2}\.?\d{3}\.?\d{3}\s*-?\s*[0-9kK]\s*$/', $rut)) {
            return false;
        }

        $clean = self::clean($rut);

        if (strlen($clean) < 8 || strlen($clean) > 9) {
            return false;
        }

        $body = substr($clean, 0, -1);
        $dv   = substr($clean, -1);

        if (! ctype_digit($body)) {
            return false;
        }

        $number = (int) $body;

        if ($number < self::MIN_BODY || $number > self::MAX_BODY) {
            return false;
        }

        return self::dv($number) === $dv;
    }

    /** Devuelve `12345678-5` o null si el RUT es inválido. */
    public static function normalize(?string $rut): ?string
    {
        if (! self::isValid($rut)) {
            return null;
        }

        $clean = self::clean((string) $rut);

        return substr($clean, 0, -1) . '-' . substr($clean, -1);
    }

    /** Formato legible `12.345.678-5`. Si no es válido, devuelve la entrada limpia. */
    public static function format(string $rut, bool $dots = true): string
    {
        $normalized = self::normalize($rut);

        if ($normalized === null) {
            return self::clean($rut);
        }

        [$body, $dv] = explode('-', $normalized);

        return ($dots ? number_format((int) $body, 0, ',', '.') : $body) . '-' . $dv;
    }

    /**
     * Versión parcialmente oculta para mostrar (nunca el RUT completo): `•.•••.678-5`.
     */
    public static function mask(string $rut): string
    {
        $normalized = self::normalize($rut);

        if ($normalized === null) {
            return '••••••••-•';
        }

        [$body, $dv] = explode('-', $normalized);
        $visible     = substr($body, -3);
        $hidden      = str_repeat('•', max(strlen($body) - 3, 0));

        return substr($hidden, 0, -3) . '.' . substr($hidden, -3) . '.' . $visible . '-' . $dv;
    }
}
