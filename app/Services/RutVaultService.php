<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\Rut;
use InvalidArgumentException;
use Throwable;

/**
 * Almacenamiento seguro del RUT.
 *
 * - `rut_enc`:  RUT normalizado cifrado (AES-256 vía CI Encrypter, clave en .env).
 * - `rut_hash`: HMAC-SHA256 con "pepper" (no reversible) con índice UNIQUE para evitar duplicados.
 *
 * El RUT nunca se guarda ni se loguea en claro.
 */
class RutVaultService
{
    /**
     * @return array{normalized: string, hash: string, enc: string}
     */
    public function seal(string $rut): array
    {
        $normalized = Rut::normalize($rut);

        if ($normalized === null) {
            throw new InvalidArgumentException('RUT inválido.');
        }

        return [
            'normalized' => $normalized,
            'hash'       => $this->hash($normalized),
            'enc'        => $this->encrypt($normalized),
        ];
    }

    public function hash(string $normalizedRut): string
    {
        return hash_hmac('sha256', $normalizedRut, $this->pepper());
    }

    public function encrypt(string $normalizedRut): string
    {
        return base64_encode(service('encrypter')->encrypt($normalizedRut));
    }

    /** Descifra el RUT. Solo debe invocarse con permiso `users.view_sensitive` y dejando auditoría. */
    public function decrypt(?string $encrypted): ?string
    {
        if ($encrypted === null || $encrypted === '') {
            return null;
        }

        try {
            $raw = base64_decode($encrypted, true);

            return $raw === false ? null : service('encrypter')->decrypt($raw);
        } catch (Throwable $e) {
            log_message('error', 'No se pudo descifrar un RUT: ' . $e->getMessage());

            return null;
        }
    }

    /** ¿Existe otro registro (usuario o empresa) con este RUT? */
    public function isTaken(string $rut, ?int $exceptUserId = null, ?int $exceptBusinessId = null): bool
    {
        $normalized = Rut::normalize($rut);
        if ($normalized === null) {
            return false;
        }

        $hash = $this->hash($normalized);

        $users = db_connect()->table('users')->where('rut_hash', $hash);
        if ($exceptUserId !== null) {
            $users->where('id !=', $exceptUserId);
        }
        if ($users->countAllResults() > 0) {
            return true;
        }

        $businesses = db_connect()->table('business_profiles')->where('rut_hash', $hash);
        if ($exceptBusinessId !== null) {
            $businesses->where('id !=', $exceptBusinessId);
        }

        return $businesses->countAllResults() > 0;
    }

    private function pepper(): string
    {
        $configured = (string) platform()->rutPepper;
        if ($configured !== '') {
            return $configured;
        }

        if (ENVIRONMENT === 'production') {
            throw new \RuntimeException('Falta `platform.rutPepper` en .env (obligatorio en producción).');
        }

        // Desarrollo/tests: se deriva de la clave de cifrado para no exigir configuración extra.
        return hash_hkdf('sha256', (string) config('Encryption')->key ?: 'yobusco-dev', 32, 'yobusco-rut-pepper');
    }
}
