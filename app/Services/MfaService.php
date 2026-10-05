<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\User;
use App\Libraries\Password;
use App\Libraries\Totp;
use App\Models\LoginAttemptModel;
use App\Models\UserMfaModel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Throwable;

/**
 * Verificación en dos pasos (TOTP + códigos de recuperación).
 *
 * - El secreto se guarda cifrado; los códigos de recuperación, solo como HMAC (no se pueden leer después).
 * - Un código TOTP no sirve dos veces (se recuerda el último periodo usado).
 * - Los intentos fallidos se limitan con el mismo mecanismo de bloqueo del inicio de sesión.
 * - El personal con acceso al panel debe tenerla activa (ajuste security.require_2fa_staff, activo por defecto
 *   en producción).
 */
class MfaService
{
    public const RECOVERY_CODES = 10;

    private const RECOVERY_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    // ------------------------------------------------------------------
    // Estado
    // ------------------------------------------------------------------

    /** @return array<string, mixed>|null */
    public function row(int $userId): ?array
    {
        return model(UserMfaModel::class)->find($userId);
    }

    public function isEnabled(int $userId): bool
    {
        $row = $this->row($userId);

        return $row !== null && $row['enabled_at'] !== null;
    }

    public function recoveryCodesLeft(int $userId): int
    {
        return count($this->row($userId)['recovery_codes'] ?? []);
    }

    /** ¿Este usuario está obligado a tener 2FA? (personal con acceso al panel) */
    public function requiredFor(User $user): bool
    {
        if (! service('permissions')->roleHas($user->role_id, 'admin.access')) {
            return false;
        }

        return service('settings')->bool('security.require_2fa_staff', ENVIRONMENT === 'production');
    }

    // ------------------------------------------------------------------
    // Activación
    // ------------------------------------------------------------------

    /**
     * Datos para configurar la app autenticadora. Si ya hay una configuración sin confirmar se reutiliza el mismo
     * secreto (así recargar la página no invalida el QR que el usuario ya escaneó).
     *
     * @return array{secret: string, uri: string, qr: string}|null null si ya está activa
     */
    public function beginSetup(User $user): ?array
    {
        $row = $this->row($user->id);
        if ($row !== null && $row['enabled_at'] !== null) {
            return null;
        }

        $secret = $row !== null ? $this->decrypt((string) $row['secret_encrypted']) : null;

        if (empty($secret)) {
            $secret = Totp::generateSecret();
            model(UserMfaModel::class)->upsert(['user_id' => $user->id], [
                'secret_encrypted' => $this->encrypt($secret), 'enabled_at' => null, 'last_used_step' => null, 'recovery_codes' => null,
            ]);
        }

        $uri = Totp::uri($secret, $user->email, (string) setting('site.name', 'YoBusco'));

        return ['secret' => $secret, 'uri' => $uri, 'qr' => $this->qrSvg($uri)];
    }

    /**
     * Confirma la configuración con un primer código válido y entrega los códigos de recuperación (única vez).
     *
     * @return array{ok: bool, error?: string, recovery?: list<string>}
     */
    public function confirmSetup(User $user, string $code): array
    {
        $row = $this->row($user->id);
        if ($row === null || $row['enabled_at'] !== null) {
            return ['ok' => false, 'error' => 'Primero inicia la configuración de la verificación en dos pasos.'];
        }

        if ($this->lockedOut($user->id)) {
            return ['ok' => false, 'error' => 'Demasiados intentos. Espera unos minutos y vuelve a intentarlo.'];
        }

        $secret = $this->decrypt((string) $row['secret_encrypted']);
        $step   = $secret === null ? null : Totp::verify($secret, $code, time());
        if ($step === null) {
            $this->recordFailure($user->id);

            return ['ok' => false, 'error' => 'El código no es correcto. Revisa que la hora de tu teléfono esté en automático.'];
        }

        [$plain, $hashes] = $this->newRecoveryCodes();
        model(UserMfaModel::class)->update($user->id, ['enabled_at' => now_db(), 'last_used_step' => $step, 'recovery_codes' => $hashes]);
        $this->clearFailures($user->id);

        service('audit')->log('mfa_enabled', 'user', $user->id, [], [], [], $user->id);
        $this->alert($user, 'Activaste la verificación en dos pasos', 'Desde ahora te pediremos un código de tu app autenticadora al iniciar sesión. Si no fuiste tú, cambia tu contraseña y contáctanos.');

        return ['ok' => true, 'recovery' => $plain];
    }

    // ------------------------------------------------------------------
    // Verificación
    // ------------------------------------------------------------------

    /** ¿Demasiados intentos fallidos recientes? */
    public function lockedOut(int $userId): bool
    {
        return service('auth')->lockState($this->identifier($userId), client_ip()) > 0;
    }

    /**
     * Acepta un código TOTP vigente (una sola vez) o un código de recuperación (se consume).
     */
    public function verify(int $userId, string $code): bool
    {
        $row = $this->row($userId);
        if ($row === null || $row['enabled_at'] === null || $this->lockedOut($userId)) {
            return false;
        }

        $secret = $this->decrypt((string) $row['secret_encrypted']);
        $digits = preg_replace('/\s+/', '', $code) ?? '';

        if ($secret !== null && preg_match('/^\d{6}$/', $digits) === 1) {
            $step = Totp::verify($secret, $digits, time(), 1, $row['last_used_step'] !== null ? (int) $row['last_used_step'] : null);
            if ($step !== null) {
                model(UserMfaModel::class)->update($userId, ['last_used_step' => $step]);
                $this->clearFailures($userId);

                return true;
            }
        } elseif ($this->consumeRecoveryCode($userId, $code)) {
            $this->clearFailures($userId);
            service('audit')->log('mfa_recovery_code_used', 'user', $userId, [], [], ['left' => $this->recoveryCodesLeft($userId)], $userId);

            return true;
        }

        $this->recordFailure($userId);
        service('audit')->log('mfa_failed', 'user', $userId, [], [], [], $userId);

        return false;
    }

    // ------------------------------------------------------------------
    // Gestión
    // ------------------------------------------------------------------

    /**
     * Desactiva la verificación. Pide la contraseña (si la cuenta tiene) y un código vigente; el personal obligado
     * a tenerla no puede desactivarla.
     *
     * @return array{ok: bool, error?: string}
     */
    public function disable(User $user, string $password, string $code): array
    {
        if (! $this->isEnabled($user->id)) {
            return ['ok' => false, 'error' => 'La verificación en dos pasos no está activa.'];
        }

        if ($this->requiredFor($user)) {
            return ['ok' => false, 'error' => 'Tu rol exige verificación en dos pasos: no se puede desactivar.'];
        }

        $check = $this->reauthenticate($user, $password, $code);
        if (! $check['ok']) {
            return $check;
        }

        model(UserMfaModel::class)->delete($user->id);
        service('auth')->revokeAllRemembered($user->id);
        service('audit')->log('mfa_disabled', 'user', $user->id, [], [], [], $user->id);
        $this->alert($user, 'Desactivaste la verificación en dos pasos', 'Si no fuiste tú, cambia tu contraseña de inmediato y contáctanos.');

        return ['ok' => true];
    }

    /**
     * Genera códigos de recuperación nuevos (los anteriores dejan de servir).
     *
     * @return array{ok: bool, error?: string, recovery?: list<string>}
     */
    public function regenerateRecoveryCodes(User $user, string $password, string $code): array
    {
        if (! $this->isEnabled($user->id)) {
            return ['ok' => false, 'error' => 'Activa primero la verificación en dos pasos.'];
        }

        $check = $this->reauthenticate($user, $password, $code);
        if (! $check['ok']) {
            return $check;
        }

        [$plain, $hashes] = $this->newRecoveryCodes();
        model(UserMfaModel::class)->update($user->id, ['recovery_codes' => $hashes]);
        service('audit')->log('mfa_recovery_regenerated', 'user', $user->id, [], [], [], $user->id);

        return ['ok' => true, 'recovery' => $plain];
    }

    /** Un administrador con permiso la restablece (p. ej. perdió su teléfono y sus códigos). */
    public function adminReset(int $userId, int $actorId): bool
    {
        $actor = service('users')->find($actorId);
        $user  = service('users')->find($userId);
        if ($actor === null || $user === null || ! service('permissions')->roleHas($actor->role_id, 'roles.assign_admin') || $this->row($userId) === null) {
            return false;
        }

        model(UserMfaModel::class)->delete($userId);
        service('auth')->revokeAllRemembered($userId);
        service('audit')->log('mfa_reset_by_admin', 'user', $userId, [], [], ['actor' => $actorId], $actorId);
        $this->alert($user, 'Restablecimos tu verificación en dos pasos', 'Un administrador la restableció. Vuelve a activarla desde Seguridad; si no lo solicitaste, avísanos.');

        return true;
    }

    // ------------------------------------------------------------------
    // Internos
    // ------------------------------------------------------------------

    /** @return array{ok: bool, error?: string} */
    private function reauthenticate(User $user, string $password, string $code): array
    {
        if ($user->hasPassword() && ! Password::verify($password, (string) $user->password_hash)) {
            return ['ok' => false, 'error' => 'La contraseña no es correcta.'];
        }

        if (! $this->verify($user->id, $code)) {
            return ['ok' => false, 'error' => 'El código no es correcto.'];
        }

        return ['ok' => true];
    }

    /** @return array{0: list<string>, 1: list<string>} códigos en claro y sus hashes */
    private function newRecoveryCodes(): array
    {
        $plain = $hashes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $raw = '';
            for ($j = 0; $j < 10; $j++) {
                $raw .= self::RECOVERY_ALPHABET[random_int(0, strlen(self::RECOVERY_ALPHABET) - 1)];
            }
            $plain[]  = substr($raw, 0, 5) . '-' . substr($raw, 5);
            $hashes[] = $this->hashRecovery($raw);
        }

        return [$plain, $hashes];
    }

    private function consumeRecoveryCode(int $userId, string $input): bool
    {
        $normalized = preg_replace('/[^a-z0-9]/', '', strtolower($input)) ?? '';
        if (strlen($normalized) !== 10) {
            return false;
        }

        $hash = $this->hashRecovery($normalized);
        $db   = db_connect();
        $db->transStart();
        $db->query('SELECT user_id FROM user_mfa WHERE user_id = ? FOR UPDATE', [$userId]);
        $row   = $this->row($userId);
        $codes = $row['recovery_codes'] ?? [];
        $index = array_search($hash, $codes, true);

        if ($index !== false) {
            unset($codes[$index]);
            model(UserMfaModel::class)->update($userId, ['recovery_codes' => array_values($codes)]);
        }
        $db->transComplete();

        return $index !== false;
    }

    private function hashRecovery(string $normalized): string
    {
        return hash_hmac('sha256', $normalized, (string) config(\Config\Encryption::class)->key);
    }

    private function identifier(int $userId): string
    {
        return 'mfa:' . $userId;
    }

    private function recordFailure(int $userId): void
    {
        model(LoginAttemptModel::class)->insert([
            'identifier' => $this->identifier($userId), 'ip' => client_ip(), 'success' => 0, 'user_agent' => client_user_agent(),
        ]);
    }

    private function clearFailures(int $userId): void
    {
        model(LoginAttemptModel::class)->where('identifier', $this->identifier($userId))->delete();
    }

    private function encrypt(string $secret): string
    {
        return base64_encode(service('encrypter')->encrypt($secret));
    }

    private function decrypt(string $stored): ?string
    {
        try {
            $raw = base64_decode($stored, true);

            return $raw === false ? null : service('encrypter')->decrypt($raw);
        } catch (Throwable $e) {
            log_message('error', 'No se pudo descifrar un secreto 2FA: ' . $e->getMessage());

            return null;
        }
    }

    private function qrSvg(string $uri): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd())))->writeString($uri);

        // Se descarta la declaración XML: el SVG va incrustado en la página.
        return preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg) ?? $svg;
    }

    private function alert(User $user, string $title, string $message): void
    {
        try {
            service('mail')->send($user->email, 'security_alert', ['name' => $user->first_name, 'title' => $title, 'message' => $message, 'url' => site_url('cuenta/seguridad')]);
        } catch (Throwable $e) {
            log_message('error', 'No se pudo enviar el aviso de 2FA: ' . $e->getMessage());
        }
    }
}
