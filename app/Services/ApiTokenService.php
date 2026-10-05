<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\User;
use App\Models\ApiTokenModel;

/**
 * Tokens personales de la API (Authorization: Bearer ybk_…).
 *
 *  - El token completo se muestra UNA vez al crearlo; en la base solo queda su hash SHA-256 (el token tiene 192 bits
 *    aleatorios, por eso basta un hash rápido).
 *  - Ámbitos: read (solo consultas) y write (además crea/modifica publicaciones).
 *  - Acceso solo mientras el plan del dueño incluya la función api_access: si baja de plan, sus tokens dejan de servir
 *    (no se borran).
 */
class ApiTokenService
{
    public const MAX_ACTIVE_PER_USER = 10;

    private const FORMAT = '/^ybk_[a-f0-9]{48}$/';

    /** @var array{token: array<string, mixed>, user: User}|null autenticación de la petición en curso */
    private ?array $current = null;

    // ------------------------------------------------------------------
    // Gestión (desde la cuenta del usuario)
    // ------------------------------------------------------------------

    public function canUse(int $userId): bool
    {
        return service('featureGate')->flag($userId, 'api_access');
    }

    /**
     * @return array{ok: bool, error?: string, token?: string, id?: int}
     */
    public function create(User $user, string $name, string $scope = 'read', ?int $expiresInDays = null): array
    {
        if (! $this->canUse($user->id)) {
            return ['ok' => false, 'error' => 'Tu plan no incluye acceso por API.'];
        }

        $name = mb_substr(trim(strip_tags($name)), 0, 80);
        if (mb_strlen($name) < 2) {
            return ['ok' => false, 'error' => 'Ponle un nombre al token (por ejemplo, el sistema que lo usará).'];
        }

        if (! in_array($scope, ['read', 'write'], true)) {
            return ['ok' => false, 'error' => 'Ámbito no válido.'];
        }

        if (count($this->forUser($user->id)) >= self::MAX_ACTIVE_PER_USER) {
            return ['ok' => false, 'error' => 'Llegaste al máximo de ' . self::MAX_ACTIVE_PER_USER . ' tokens activos. Revoca alguno para crear otro.'];
        }

        $token = 'ybk_' . bin2hex(random_bytes(24));
        $id    = model(ApiTokenModel::class)->insert([
            'user_id' => $user->id, 'name' => $name, 'token_prefix' => substr($token, 0, 12), 'token_hash' => hash('sha256', $token),
            'scope' => $scope, 'expires_at' => $expiresInDays !== null && $expiresInDays > 0 ? now_db($expiresInDays * 86400) : null,
        ], true);

        service('audit')->log('api_token_created', 'api_token', (int) $id, [], ['name' => $name, 'scope' => $scope], [], $user->id);

        return ['ok' => true, 'token' => $token, 'id' => (int) $id];
    }

    /**
     * Tokens activos del usuario (sin revocar ni vencidos).
     *
     * @return list<array<string, mixed>>
     */
    public function forUser(int $userId): array
    {
        return model(ApiTokenModel::class)->where('user_id', $userId)->where('revoked_at', null)
            ->groupStart()->where('expires_at', null)->orWhere('expires_at >', now_db())->groupEnd()
            ->orderBy('id', 'DESC')->findAll();
    }

    public function revoke(int $userId, int $tokenId): bool
    {
        $model = model(ApiTokenModel::class);
        $row   = $model->where(['id' => $tokenId, 'user_id' => $userId, 'revoked_at' => null])->first();
        if ($row === null) {
            return false;
        }

        $model->update($tokenId, ['revoked_at' => now_db()]);
        service('audit')->log('api_token_revoked', 'api_token', $tokenId, [], [], [], $userId);

        return true;
    }

    // ------------------------------------------------------------------
    // Autenticación de una petición
    // ------------------------------------------------------------------

    /**
     * @return array{ok: bool, status?: int, code?: string, message?: string, token?: array<string, mixed>, user?: User}
     */
    public function authenticate(string $authorizationHeader): array
    {
        if (preg_match('/^Bearer\s+(\S+)$/i', trim($authorizationHeader), $m) !== 1) {
            return $this->fail(401, 'missing_token', 'Envía tu token en la cabecera Authorization: Bearer ybk_…');
        }

        $token = $m[1];
        if (preg_match(self::FORMAT, $token) !== 1) {
            return $this->fail(401, 'invalid_token', 'El token no es válido.');
        }

        $row = model(ApiTokenModel::class)->where('token_hash', hash('sha256', $token))->first();
        if ($row === null || $row['revoked_at'] !== null || ($row['expires_at'] !== null && strtotime((string) $row['expires_at']) < time())) {
            return $this->fail(401, 'invalid_token', 'El token no es válido, fue revocado o venció.');
        }

        $user = service('users')->find((int) $row['user_id']);
        if ($user === null || ! $user->canLogin()) {
            return $this->fail(403, 'account_inactive', 'La cuenta dueña del token no está activa.');
        }

        if (! $this->canUse($user->id)) {
            return $this->fail(403, 'plan_required', 'El plan de esta cuenta ya no incluye acceso por API.');
        }

        $this->touch($row);

        return ['ok' => true, 'token' => $row, 'user' => $user];
    }

    /** ¿Este token puede ejecutar este método HTTP? (GET/HEAD = read; el resto = write) */
    public function allows(array $token, string $httpMethod): bool
    {
        return in_array(strtoupper($httpMethod), ['GET', 'HEAD'], true) || $token['scope'] === 'write';
    }

    /** @param array<string, mixed> $token */
    public function setCurrent(array $token, User $user): void
    {
        $this->current = ['token' => $token, 'user' => $user];
    }

    public function currentUser(): ?User
    {
        return $this->current['user'] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function currentToken(): ?array
    {
        return $this->current['token'] ?? null;
    }

    // ------------------------------------------------------------------

    /** @return array{ok: false, status: int, code: string, message: string} */
    private function fail(int $status, string $code, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'code' => $code, 'message' => $message];
    }

    /** Registra el uso (como máximo una escritura por minuto y token). */
    private function touch(array $row): void
    {
        if ($row['last_used_at'] !== null && strtotime((string) $row['last_used_at']) > time() - 60) {
            return;
        }

        model(ApiTokenModel::class)->update((int) $row['id'], ['last_used_at' => now_db(), 'last_used_ip' => client_ip()]);
    }
}
