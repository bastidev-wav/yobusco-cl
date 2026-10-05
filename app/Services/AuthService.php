<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\User;
use App\Libraries\Password;
use App\Models\LoginAttemptModel;
use App\Models\RememberTokenModel;
use App\Models\UserModel;
use CodeIgniter\I18n\Time;
use Config\Platform;

/**
 * Autenticación por sesión + "recordarme" seguro.
 *
 * Defensas: hash Argon2id, regeneración de sesión al iniciar (anti fijación), bloqueo por
 * intentos fallidos (por identificador y por IP), igualación de tiempos si el usuario no
 * existe, tokens "recordarme" con selector/validador hasheado y rotación, e invalidación de
 * sesiones previas tras un cambio de contraseña (`password_changed_at`).
 */
class AuthService
{
    private const REMEMBER_COOKIE = 'yb_remember';

    /** Segundos que dura el ingreso pendiente de segundo factor. */
    private const MFA_WINDOW = 600;

    private ?User $user = null;

    private bool $resolved = false;

    public function __construct(
        private readonly ?Platform $config = null,
        private readonly ?PermissionService $permissions = null,
    ) {
    }

    // ------------------------------------------------------------------
    // Estado actual
    // ------------------------------------------------------------------

    public function user(): ?User
    {
        if ($this->resolved) {
            return $this->user;
        }

        $this->resolved = true;
        $session        = session();
        $id             = $session->get('user_id');

        if ($id !== null) {
            $user = $this->loadUser((int) $id);

            if ($user !== null && $this->sessionStillValid($user, (int) $session->get('auth_at'))) {
                return $this->user = $user;
            }

            $this->forgetSession();
        }

        return $this->user = $this->loginFromRememberCookie();
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function id(): ?int
    {
        return $this->user()?->id;
    }

    public function can(string $permission): bool
    {
        $user = $this->user();

        return $user !== null && $this->permissions()->roleHas($user->role_id, $permission);
    }

    public function hasRole(string ...$codes): bool
    {
        $user = $this->user();

        return $user !== null && in_array($user->roleCode(), $codes, true);
    }

    public function isStaff(): bool
    {
        return $this->can('admin.access');
    }

    /** Fuerza la recarga del usuario actual (tras editar su perfil o rol). */
    public function refresh(): void
    {
        $this->resolved = false;
        $this->user     = null;
    }

    // ------------------------------------------------------------------
    // Login / logout
    // ------------------------------------------------------------------

    /**
     * @return array{ok: bool, user: ?User, error: ?string, retryAfter: int}
     */
    public function attempt(string $email, string $password, bool $remember = false): array
    {
        $identifier = $this->normalizeIdentifier($email);
        $ip         = client_ip();

        $lock = $this->lockState($identifier, $ip);
        if ($lock > 0) {
            return ['ok' => false, 'user' => null, 'error' => 'locked', 'retryAfter' => $lock];
        }

        $user = model(UserModel::class)->where('email', $identifier)->first();
        $hash = $user?->password_hash;

        // Igualar tiempos de respuesta: siempre se verifica un hash.
        $valid = Password::verify($password, $hash ?: Password::dummyHash()) && $hash !== null && $hash !== '';

        if (! $valid || $user === null) {
            $this->recordAttempt($identifier, $ip, false);
            $locked = $this->lockState($identifier, $ip);

            if ($locked > 0) {
                service('audit')->log('login_locked', 'user', $user?->id, [], [], ['identifier_hash' => substr(hash('sha256', $identifier), 0, 12)], $user?->id);
            }

            return ['ok' => false, 'user' => null, 'error' => $locked > 0 ? 'locked' : 'invalid', 'retryAfter' => $locked];
        }

        if ($user->status === 'banned' || $user->status === 'deleted') {
            return ['ok' => false, 'user' => null, 'error' => 'banned', 'retryAfter' => 0];
        }

        if ($user->status === 'suspended') {
            return ['ok' => false, 'user' => null, 'error' => 'suspended', 'retryAfter' => 0];
        }

        if (Password::needsRehash((string) $hash)) {
            model(UserModel::class)->update($user->id, ['password_hash' => Password::hash($password)]);
        }

        if (! $this->loginUser($user, $remember, 'password')) {
            return ['ok' => false, 'user' => null, 'error' => 'mfa_required', 'retryAfter' => 0];
        }

        return ['ok' => true, 'user' => $this->user, 'error' => null, 'retryAfter' => 0];
    }

    /**
     * Inicia sesión para un usuario ya autenticado por otro medio (registro, OAuth, reset).
     *
     * Si la cuenta tiene verificación en dos pasos NO inicia sesión todavía: deja el ingreso pendiente en la sesión
     * (válido 10 minutos) y devuelve false; se completa con completeMfa().
     *
     * @return bool true = sesión iniciada, false = falta el segundo factor
     */
    public function loginUser(User $user, bool $remember = false, string $method = 'password'): bool
    {
        if (service('mfa')->isEnabled($user->id)) {
            session()->set('mfa_pending', ['user_id' => $user->id, 'remember' => $remember, 'method' => $method, 'expires' => time() + self::MFA_WINDOW]);

            return false;
        }

        $this->finishLogin($user, $remember, $method);

        return true;
    }

    /** Ingreso que espera el segundo factor, o null si no hay (o venció). */
    public function pendingMfa(): ?User
    {
        $pending = session()->get('mfa_pending');
        if (! is_array($pending) || (int) ($pending['expires'] ?? 0) < time()) {
            session()->remove('mfa_pending');

            return null;
        }

        $user = $this->loadUser((int) $pending['user_id']);

        return $user !== null && $user->canLogin() ? $user : null;
    }

    public function cancelMfa(): void
    {
        session()->remove('mfa_pending');
    }

    /**
     * Segundo paso del ingreso: valida el código (o un código de recuperación) y recién ahí inicia la sesión.
     *
     * @return array{ok: bool, user: ?User, error: ?string, retryAfter: int}
     */
    public function completeMfa(string $code): array
    {
        $user = $this->pendingMfa();
        if ($user === null) {
            return ['ok' => false, 'user' => null, 'error' => 'expired', 'retryAfter' => 0];
        }

        $mfa = service('mfa');
        if ($mfa->lockedOut($user->id)) {
            return ['ok' => false, 'user' => null, 'error' => 'locked', 'retryAfter' => $this->lockState('mfa:' . $user->id, client_ip())];
        }

        if (! $mfa->verify($user->id, $code)) {
            return ['ok' => false, 'user' => null, 'error' => $mfa->lockedOut($user->id) ? 'locked' : 'invalid', 'retryAfter' => 0];
        }

        $pending = (array) session()->get('mfa_pending');
        session()->remove('mfa_pending');
        $this->finishLogin($user, (bool) ($pending['remember'] ?? false), (string) ($pending['method'] ?? 'password') . '+mfa');

        return ['ok' => true, 'user' => $this->user, 'error' => null, 'retryAfter' => 0];
    }

    private function finishLogin(User $user, bool $remember, string $method): void
    {
        $session = session();
        $session->regenerate(true);
        $session->set(['user_id' => $user->id, 'auth_at' => time()]);

        model(UserModel::class)->update($user->id, [
            'last_login_at' => now_db(),
            'last_login_ip' => client_ip(),
        ]);

        $this->clearAttempts($this->normalizeIdentifier($user->email));

        if ($remember) {
            $this->issueRememberToken($user->id);
        }

        $this->resolved = false;
        $this->user     = null;
        $this->user();

        service('audit')->log('login', 'user', $user->id, [], [], ['method' => $method], $user->id);
        service('analytics')->track('login', ['user_id' => $user->id, 'meta' => ['method' => $method]]);
    }
    public function logout(): void
    {
        $user = $this->user();

        helper('cookie');
        $cookie = get_cookie(self::REMEMBER_COOKIE);
        if ($cookie && str_contains($cookie, ':')) {
            [$selector] = explode(':', $cookie, 2);
            model(RememberTokenModel::class)->where('selector', $selector)->delete();
        }
        delete_cookie(self::REMEMBER_COOKIE);

        if ($user !== null) {
            service('audit')->log('logout', 'user', $user->id, [], [], [], $user->id);
        }

        $this->forgetSession();
        session()->destroy();
        $this->user     = null;
        $this->resolved = true;
    }

    /** Cierra la sesión de TODOS los dispositivos del usuario (borra tokens "recordarme"). */
    public function revokeAllRemembered(int $userId): void
    {
        model(RememberTokenModel::class)->where('user_id', $userId)->delete();
    }

    // ------------------------------------------------------------------
    // Bloqueo por fuerza bruta
    // ------------------------------------------------------------------

    /**
     * Segundos restantes de bloqueo (0 = no bloqueado).
     */
    public function lockState(string $identifier, string $ip): int
    {
        $config = $this->config();
        $window = $config->loginLockMinutes * 60;
        $since  = date('Y-m-d H:i:s', time() - $window);
        $model  = model(LoginAttemptModel::class);

        $byIdentifier = $model->where(['identifier' => $identifier, 'success' => 0])->where('created_at >=', $since)->countAllResults();
        $byIp         = $model->where(['ip' => $ip, 'success' => 0])->where('created_at >=', $since)->countAllResults();

        if ($byIdentifier < $config->maxLoginAttempts && $byIp < $config->maxLoginAttemptsPerIp) {
            return 0;
        }

        $oldest = $model->select('created_at')->where('success', 0)->where('created_at >=', $since)
            ->groupStart()->where('identifier', $identifier)->orWhere('ip', $ip)->groupEnd()
            ->orderBy('created_at', 'ASC')->first();

        $oldestTs = $oldest ? strtotime($oldest['created_at']) : time();

        return max(($oldestTs + $window) - time(), 1);
    }

    public function normalizeIdentifier(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    // ------------------------------------------------------------------
    // Internos
    // ------------------------------------------------------------------

    private function recordAttempt(string $identifier, string $ip, bool $success): void
    {
        model(LoginAttemptModel::class)->insert([
            'identifier' => $identifier, 'ip' => $ip, 'success' => $success ? 1 : 0,
            'user_agent' => client_user_agent(),
        ]);
    }

    private function clearAttempts(string $identifier): void
    {
        model(LoginAttemptModel::class)->where('identifier', $identifier)->delete();
    }

    private function loadUser(int $id): ?User
    {
        return model(UserModel::class)
            ->select('users.*, roles.code AS role_code')
            ->join('roles', 'roles.id = users.role_id')
            ->find($id);
    }

    private function sessionStillValid(User $user, int $authAt): bool
    {
        if (! $user->canLogin()) {
            return false;
        }

        $changed = $user->password_changed_at;
        if ($changed instanceof Time && $changed->getTimestamp() > $authAt) {
            return false;
        }

        return true;
    }

    private function forgetSession(): void
    {
        session()->remove(['user_id', 'auth_at']);
    }

    private function issueRememberToken(int $userId): void
    {
        helper('cookie');
        $selector  = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $days      = $this->config()->rememberDays;

        model(RememberTokenModel::class)->insert([
            'user_id'        => $userId,
            'selector'       => $selector,
            'validator_hash' => hash('sha256', $validator),
            'user_agent'     => client_user_agent(),
            'ip'             => client_ip(),
            'expires_at'     => now_db($days * 86400),
            'last_used_at'   => now_db(),
        ]);

        set_cookie(self::REMEMBER_COOKIE, $selector . ':' . $validator, $days * 86400);
    }

    private function loginFromRememberCookie(): ?User
    {
        helper('cookie');
        $cookie = get_cookie(self::REMEMBER_COOKIE);

        if (! is_string($cookie) || substr_count($cookie, ':') !== 1) {
            return null;
        }

        [$selector, $validator] = explode(':', $cookie, 2);
        $tokens = model(RememberTokenModel::class);
        $row    = $tokens->where('selector', $selector)->first();

        if ($row === null || strtotime($row['expires_at']) < time()) {
            delete_cookie(self::REMEMBER_COOKIE);

            return null;
        }

        if (! hash_equals($row['validator_hash'], hash('sha256', $validator))) {
            // Selector válido con validador incorrecto: posible robo de cookie => se revocan todas.
            $this->revokeAllRemembered((int) $row['user_id']);
            delete_cookie(self::REMEMBER_COOKIE);
            service('audit')->log('remember_token_theft_suspected', 'user', (int) $row['user_id'], [], [], [], (int) $row['user_id']);

            return null;
        }

        $user = $this->loadUser((int) $row['user_id']);
        if ($user === null || ! $user->canLogin()) {
            return null;
        }

        // Rotación del validador en cada uso.
        $newValidator = bin2hex(random_bytes(32));
        $tokens->update($row['id'], ['validator_hash' => hash('sha256', $newValidator), 'last_used_at' => now_db()]);
        set_cookie(self::REMEMBER_COOKIE, $selector . ':' . $newValidator, $this->config()->rememberDays * 86400);

        $session = session();
        $session->regenerate(true);
        $session->set(['user_id' => $user->id, 'auth_at' => time()]);

        return $user;
    }

    private function config(): Platform
    {
        return $this->config ?? config(Platform::class);
    }

    private function permissions(): PermissionService
    {
        return $this->permissions ?? service('permissions');
    }
}
