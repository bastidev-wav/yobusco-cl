<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Utilidades de texto: slug, normalización sin tildes, tokenización y recortes.
 */
final class Text
{
    /** Minúsculas y sin tildes/diacríticos (ñ -> n). Ideal para comparar y buscar. */
    public static function ascii(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');

        if (function_exists('transliterator_transliterate')) {
            $converted = transliterator_transliterate('Any-Latin; Latin-ASCII', $text);
            if (is_string($converted)) {
                return $converted;
            }
        }

        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);

        return is_string($converted) ? $converted : $text;
    }

    public static function slug(string $text, int $maxLength = 80): string
    {
        $slug = preg_replace('/[^a-z0-9]+/', '-', self::ascii($text)) ?? '';
        $slug = trim($slug, '-');

        if (strlen($slug) > $maxLength) {
            $slug = rtrim(substr($slug, 0, $maxLength), '-');
        }

        return $slug === '' ? 'n-a' : $slug;
    }

    /**
     * Normaliza para comparaciones: sin tildes, sin signos, espacios simples.
     */
    public static function normalize(string $text): string
    {
        $text = preg_replace('/[^a-z0-9\s]+/', ' ', self::ascii($text)) ?? '';

        return trim(preg_replace('/\s+/', ' ', $text) ?? '');
    }

    /**
     * @return list<string> tokens normalizados (sin duplicados)
     */
    public static function tokens(string $text, int $minLength = 2): array
    {
        $tokens = array_filter(
            explode(' ', self::normalize($text)),
            static fn (string $t): bool => strlen($t) >= $minLength,
        );

        return array_values(array_unique($tokens));
    }

    /** Corta en límite de palabra y agrega «…» si hizo falta. */
    public static function excerpt(string $text, int $length = 160): string
    {
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? '');

        if (mb_strlen($text) <= $length) {
            return $text;
        }

        $cut   = mb_substr($text, 0, $length);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > $length * 0.6 ? mb_substr($cut, 0, $space) : $cut, " ,.;:-") . '…';
    }

    /** UUID v4 (RFC 4122). */
    public static function uuid(): string
    {
        $bytes    = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /** Hash estable del contenido para detectar duplicados (título + descripción normalizados). */
    public static function contentHash(string ...$parts): string
    {
        return hash('sha256', implode('|', array_map([self::class, 'normalize'], $parts)));
    }
}
