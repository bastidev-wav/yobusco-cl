<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Contraseñas de un solo uso basadas en tiempo (TOTP, RFC 6238 / HOTP RFC 4226) con HMAC-SHA1, compatibles con
 * Google Authenticator, Microsoft Authenticator, Authy, 1Password, etc. Sin estado y sin dependencias.
 */
final class Totp
{
    public const PERIOD = 30;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Secreto aleatorio en Base32 (por defecto 160 bits, el tamaño recomendado por la RFC 4226). */
    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    public static function base32Encode(string $binary): string
    {
        $bits = '';
        foreach (str_split($binary) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }

        return $out;
    }

    /** @return string|null binario, o null si el texto no es Base32 válido */
    public static function base32Decode(string $text): ?string
    {
        $text = strtoupper(str_replace([' ', '-', '='], '', $text));
        if ($text === '' || preg_match('/^[A-Z2-7]+$/', $text) !== 1) {
            return null;
        }

        $bits = '';
        foreach (str_split($text) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr((int) bindec($byte));
            }
        }

        return $out;
    }

    /** Código vigente para un instante (segundos Unix). */
    public static function code(string $secretBase32, int $timestamp, int $digits = 6, int $period = self::PERIOD): string
    {
        $key = self::base32Decode($secretBase32);
        if ($key === null) {
            throw new \InvalidArgumentException('Secreto TOTP inválido.');
        }

        return self::hotp($key, intdiv($timestamp, $period), $digits);
    }

    /**
     * Verifica un código tolerando desfase de reloj (±`$window` periodos). Devuelve el periodo (contador) que
     * coincidió o null. Con `$afterStep` rechaza periodos ya usados: un mismo código no sirve dos veces.
     */
    public static function verify(string $secretBase32, string $code, int $timestamp, int $window = 1, ?int $afterStep = null, int $digits = 6): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (preg_match('/^\d{' . $digits . '}$/', $code) !== 1) {
            return null;
        }

        $key = self::base32Decode($secretBase32);
        if ($key === null) {
            return null;
        }

        $current = intdiv($timestamp, self::PERIOD);
        $found   = null;

        // Se recorren todas las ventanas (sin cortar al primer acierto) para no filtrar por tiempo cuál coincidió.
        for ($step = $current - $window; $step <= $current + $window; $step++) {
            if ($step < 0 || ($afterStep !== null && $step <= $afterStep)) {
                continue;
            }

            if (hash_equals(self::hotp($key, $step, $digits), $code) && $found === null) {
                $found = $step;
            }
        }

        return $found;
    }

    /** URI `otpauth://` para el código QR / alta manual en la app autenticadora. */
    public static function uri(string $secretBase32, string $account, string $issuer): string
    {
        $label = rawurlencode($issuer) . ':' . rawurlencode($account);

        return 'otpauth://totp/' . $label . '?secret=' . $secretBase32 . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=' . self::PERIOD;
    }

    private static function hotp(string $key, int $counter, int $digits): string
    {
        $hash   = hash_hmac('sha1', pack('J', $counter), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($binary % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }
}
