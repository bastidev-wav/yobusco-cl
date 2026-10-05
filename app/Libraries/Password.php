<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Hashing y política de contraseñas.
 *
 * Usa Argon2id (parámetros recomendados por OWASP: 19 MiB, 2 iteraciones, 1 hilo) y
 * recurre a bcrypt si la plataforma no lo soporta. Nunca se almacenan en texto plano.
 */
final class Password
{
    /** Contraseñas comunes que se rechazan siempre. */
    private const COMMON = [
        '123456', '12345678', '123456789', '1234567890', 'password', 'password1', 'contrasena', 'contraseña',
        'qwerty', 'qwerty123', 'abc123', 'abcd1234', '111111', '000000', 'iloveyou', 'admin123', 'letmein',
        'welcome', 'monkey', 'dragon', 'football', 'chile123', 'chile2024', 'chile2025', 'chile2026',
        'santiago', 'concepcion', 'yobusco', 'yobusco123', 'colocolo', 'universidad', 'te amo', 'teamo123',
    ];

    /** Palabras que, solas o con números/símbolos alrededor ("Password123!"), hacen una contraseña adivinable. */
    private const COMMON_WORDS = [
        'password', 'passw0rd', 'contrasena', 'clave', 'qwerty', 'qwertyuiop', 'asdfgh', 'abcdef', 'iloveyou', 'teamo', 'admin', 'administrador', 'letmein', 'welcome', 'bienvenido',
        'chile', 'santiago', 'concepcion', 'valparaiso', 'yobusco', 'colocolo', 'universidad', 'futbol', 'football', 'dragon', 'monkey', 'master', 'login', 'usuario', 'secreto',
    ];

    public static function hash(string $plain): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($plain, PASSWORD_ARGON2ID, ['memory_cost' => 19456, 'time_cost' => 2, 'threads' => 1]);
        }

        return password_hash($plain, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function verify(string $plain, ?string $hash): bool
    {
        return $hash !== null && $hash !== '' && password_verify($plain, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_needs_rehash($hash, PASSWORD_ARGON2ID, ['memory_cost' => 19456, 'time_cost' => 2, 'threads' => 1]);
        }

        return password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /** Hash "señuelo" para igualar tiempos cuando el usuario no existe. */
    public static function dummyHash(): string
    {
        static $dummy = null;

        return $dummy ??= self::hash(bin2hex(random_bytes(8)));
    }

    /**
     * Devuelve un mensaje de error en español o null si la contraseña es aceptable.
     *
     * @param array<string, string> $context email, first_name, last_name (no pueden estar contenidos)
     */
    public static function validate(string $password, int $minLength = 10, array $context = []): ?string
    {
        if (mb_strlen($password) < $minLength) {
            return "La contraseña debe tener al menos {$minLength} caracteres.";
        }

        if (mb_strlen($password) > 128) {
            return 'La contraseña no puede superar los 128 caracteres.';
        }

        if (! preg_match('/\p{L}/u', $password) || ! preg_match('/\d/', $password)) {
            return 'La contraseña debe incluir letras y números.';
        }

        $normalized = Text::ascii($password);
        if (in_array($normalized, self::COMMON, true) || in_array(strtolower($password), self::COMMON, true)) {
            return 'Esa contraseña es demasiado común. Elige una más difícil de adivinar.';
        }

        // Solo letras (sin números ni símbolos): "Password123!" => "password"; "Chile2026" => "chile".
        $lettersOnly = preg_replace('/[^a-z]/', '', strtolower($normalized)) ?? '';
        if (in_array($lettersOnly, self::COMMON_WORDS, true)) {
            return 'Esa contraseña es demasiado común. Evita palabras conocidas con números al final.';
        }

        foreach (['email', 'first_name', 'last_name'] as $key) {
            $value = Text::ascii((string) ($context[$key] ?? ''));
            $value = $key === 'email' ? explode('@', $value)[0] : $value;

            if (strlen($value) >= 4 && str_contains($normalized, $value)) {
                return 'La contraseña no puede contener tu nombre o tu correo.';
            }
        }

        if (preg_match('/^(.)\1+$/u', $password)) {
            return 'La contraseña no puede repetir un mismo carácter.';
        }

        return null;
    }
}
