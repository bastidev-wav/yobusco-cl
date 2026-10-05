<?php

declare(strict_types=1);

namespace App\Libraries\Monitoring;

/**
 * Depura el texto de un error antes de que salga del servidor (a Sentry, a un correo, a un webhook): reemplaza datos
 * personales y secretos que suelen colarse en mensajes de error (consultas SQL con valores, URL con tokens, excepciones
 * de validación…). Es una red de seguridad *razonable*, no una garantía: por eso el código no debe poner datos personales
 * en los mensajes de error.
 */
final class Scrubber
{
    private const MAX_LENGTH = 6000;

    public static function clean(string $text): string
    {
        // Rutas del servidor: más cortas y sin revelar la estructura de carpetas.
        foreach (array_filter([ROOTPATH, FCPATH]) as $root) {
            $text = str_replace([$root, str_replace('\\', '/', $root)], '', $text);
        }

        $rules = [
            // Cabeceras y credenciales.
            '/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]{8,}/i'                                   => '$1 [token]',
            '/(?<![A-Za-z0-9])(password|passwd|contrase(?:ñ|n)a|secret|token|api[_-]?key|authorization|cookie)(["\']?\s*[:=]\s*["\']?)[^\s"\'&,;)]{3,}/iu' => '$1$2[oculto]',
            // Claves con prefijo (ybk_…, sk_live_…, whsec_…).
            '/\b[a-z]{2,6}_(?:live_|test_)?[A-Za-z0-9]{16,}\b/'                                 => '[token]',
            // Correos.
            '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/'                                => '[correo]',
            // RUT chileno (12.345.678-5 / 12345678-K) y teléfonos (+56 9 1234 5678).
            '/\b\d{1,2}\.?\d{3}\.?\d{3}\s?-\s?[\dkK]\b/'                                        => '[rut]',
            '/(?<![\w.])\+?56[\s-]?9[\s-]?\d{4}[\s-]?\d{4}\b/'                                  => '[teléfono]',
            // Números de tarjeta (13 a 19 dígitos, con o sin separadores).
            '/\b(?:\d[ -]?){13,19}\b/'                                                          => '[número]',
            // Claves largas en hexadecimal/base64 (hashes, tokens): se conservan los 4 primeros para poder distinguirlas.
            '/\b([A-Fa-f0-9]{4})[A-Fa-f0-9]{28,}\b/'                                            => '$1…[hash]',
        ];

        foreach ($rules as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return mb_strlen($text) > self::MAX_LENGTH ? mb_substr($text, 0, self::MAX_LENGTH) . "\n… (recortado)" : $text;
    }
}
