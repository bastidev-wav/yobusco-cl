<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Cómo se muestra públicamente a una persona según su configuración de privacidad.
 */
final class Identity
{
    /**
     * full          => "Sergio Campos"
     * first_initial => "Sergio C."
     * alias         => alias elegido (si no hay, cae a first_initial)
     */
    public static function displayName(string $first, string $last, string $mode = 'full', ?string $alias = null): string
    {
        $first = trim($first);
        $last  = trim($last);

        if ($mode === 'alias' && $alias !== null && trim($alias) !== '') {
            return trim($alias);
        }

        $firstWord = explode(' ', $first)[0] ?? $first;
        $lastWord  = explode(' ', $last)[0] ?? $last;

        if ($mode === 'full') {
            return trim($firstWord . ' ' . $lastWord);
        }

        return trim($firstWord . ($lastWord !== '' ? ' ' . mb_strtoupper(mb_substr($lastWord, 0, 1)) . '.' : ''));
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $out   = '';

        foreach (array_slice($parts, 0, 2) as $part) {
            $out .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $out === '' ? '?' : $out;
    }
}
