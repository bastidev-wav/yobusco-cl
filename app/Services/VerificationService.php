<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\User;
use App\Libraries\Phone;
use App\Models\UserModel;
use App\Models\UserVerificationModel;
use App\Services\Sms\SmsGatewayInterface;
use Config\Platform;

/**
 * Verificaciones: correo (token por enlace), teléfono (código SMS), identidad y empresa
 * (revisión manual con evidencia) y recuperación de contraseña. Todos los tokens/códigos
 * se guardan hasheados y expiran.
 */
class VerificationService
{
    public function __construct(private readonly ?Platform $config = null)
    {
    }

    // ------------------------------------------------------------------
    // Email
    // ------------------------------------------------------------------

    /**
     * Crea un token y envía el correo de verificación.
     * Si `$newEmail` viene informado se trata de un cambio de correo (se aplica al verificar).
     *
     * @return bool false si se alcanzó el límite de envíos por hora
     */
    public function sendEmailVerification(User $user, ?string $newEmail = null): bool
    {
        $target = $newEmail !== null ? mb_strtolower(trim($newEmail)) : $user->email;

        if ($this->recentCount($user->id, 'email', 3600) >= 3) {
            return false;
        }

        $this->cancelPending($user->id, 'email');
        $token = $this->createToken($user->id, 'email', $target, $this->config()->emailTokenHours * 3600);

        service('mail')->send($target, 'verify_email', [
            'name' => $user->first_name,
            'url'  => site_url('verificar-email/' . $token),
            'hours' => $this->config()->emailTokenHours,
        ]);

        return true;
    }

    /**
     * Valida el token de correo. Devuelve el usuario verificado o null.
     */
    public function verifyEmailToken(string $token): ?User
    {
        $row = $this->findByToken('email', $token);
        if ($row === null) {
            return null;
        }

        $users = model(UserModel::class);
        $user  = $users->find((int) $row['user_id']);
        if ($user === null) {
            return null;
        }

        $target = (string) $row['target'];
        $old    = ['email' => $user->email];
        $update = ['email_verified_at' => now_db()];

        if ($target !== '' && $target !== $user->email) {
            // Cambio de correo: se confirma que nadie más lo tomó mientras tanto.
            if ($users->where('email', $target)->where('id !=', $user->id)->countAllResults() > 0) {
                return null;
            }
            $update['email'] = $target;
        }

        $users->update($user->id, $update);
        model(UserVerificationModel::class)->update($row['id'], ['status' => 'verified', 'verified_at' => now_db()]);

        if (isset($update['email'])) {
            service('audit')->log('email_changed', 'user', $user->id, $old, ['email' => $target], [], $user->id);
            service('mail')->send($old['email'], 'security_alert', [
                'name'    => $user->first_name,
                'message' => 'El correo de tu cuenta de YoBusco fue cambiado. Si no fuiste tú, contacta a soporte de inmediato.',
            ]);
        } else {
            service('audit')->log('email_verified', 'user', $user->id, [], [], [], $user->id);
        }

        return $users->find($user->id);
    }

    // ------------------------------------------------------------------
    // Teléfono
    // ------------------------------------------------------------------

    /**
     * @return array{ok: bool, error?: string}
     */
    public function sendPhoneCode(User $user, string $phone): array
    {
        $normalized = Phone::normalize($phone);
        if ($normalized === null) {
            return ['ok' => false, 'error' => 'Ingresa un teléfono chileno válido.'];
        }

        if ($this->recentCount($user->id, 'phone', 3600) >= 3) {
            return ['ok' => false, 'error' => 'Solicitaste demasiados códigos. Intenta de nuevo en una hora.'];
        }

        $taken = model(UserModel::class)->where('phone', $normalized)->where('id !=', $user->id)->countAllResults();
        if ($taken > 0) {
            return ['ok' => false, 'error' => 'Ese teléfono ya está asociado a otra cuenta.'];
        }

        $this->cancelPending($user->id, 'phone');
        $code = (string) random_int(100000, 999999);

        model(UserVerificationModel::class)->insert([
            'user_id'    => $user->id,
            'type'       => 'phone',
            'target'     => $normalized,
            'code_hash'  => $this->hashCode($code),
            'status'     => 'pending',
            'expires_at' => now_db($this->config()->smsCodeMinutes * 60),
            'ip'         => client_ip(),
        ]);

        // El teléfono se guarda (sin verificar) en la cuenta.
        if ($user->phone !== $normalized) {
            model(UserModel::class)->update($user->id, ['phone' => $normalized, 'phone_verified_at' => null]);
        }

        $this->sms()->send($normalized, "YoBusco: tu código de verificación es {$code}. Vence en {$this->config()->smsCodeMinutes} minutos. No lo compartas.");

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function verifyPhoneCode(User $user, string $code): array
    {
        $model = model(UserVerificationModel::class);
        $row   = $model->where(['user_id' => $user->id, 'type' => 'phone', 'status' => 'pending'])->orderBy('id', 'DESC')->first();

        if ($row === null || strtotime($row['expires_at']) < time()) {
            return ['ok' => false, 'error' => 'El código venció. Solicita uno nuevo.'];
        }

        if ((int) $row['attempts'] >= $this->config()->smsMaxAttempts) {
            $model->update($row['id'], ['status' => 'cancelled']);

            return ['ok' => false, 'error' => 'Demasiados intentos. Solicita un código nuevo.'];
        }

        $model->update($row['id'], ['attempts' => (int) $row['attempts'] + 1]);

        if (! hash_equals((string) $row['code_hash'], $this->hashCode(trim($code)))) {
            return ['ok' => false, 'error' => 'El código no es correcto.'];
        }

        $model->update($row['id'], ['status' => 'verified', 'verified_at' => now_db()]);
        model(UserModel::class)->update($user->id, ['phone' => $row['target'], 'phone_verified_at' => now_db()]);
        service('audit')->log('phone_verified', 'user', $user->id, [], [], [], $user->id);

        return ['ok' => true];
    }

    // ------------------------------------------------------------------
    // Identidad / empresa (revisión manual)
    // ------------------------------------------------------------------

    public function requestManualVerification(User $user, string $type, ?int $mediaId, ?string $notes): int
    {
        if (! in_array($type, ['identity', 'business'], true)) {
            throw new \InvalidArgumentException('Tipo de verificación inválido.');
        }

        $model = model(UserVerificationModel::class);
        $model->where(['user_id' => $user->id, 'type' => $type, 'status' => 'pending'])->set(['status' => 'cancelled'])->update();

        $id = $model->insert([
            'user_id' => $user->id, 'type' => $type, 'status' => 'pending',
            'evidence_media_id' => $mediaId, 'notes' => $notes, 'ip' => client_ip(),
            'expires_at' => null,
        ], true);

        service('audit')->log($type . '_verification_requested', 'user', $user->id, [], [], ['verification_id' => $id], $user->id);

        return (int) $id;
    }

    public function decideManualVerification(int $verificationId, bool $approve, int $adminId, ?string $note = null): bool
    {
        $model = model(UserVerificationModel::class);
        $row   = $model->find($verificationId);

        if ($row === null || $row['status'] !== 'pending' || ! in_array($row['type'], ['identity', 'business'], true)) {
            return false;
        }

        $model->update($verificationId, [
            'status' => $approve ? 'verified' : 'rejected', 'reviewed_by' => $adminId,
            'reviewed_at' => now_db(), 'verified_at' => $approve ? now_db() : null, 'notes' => $note ?? $row['notes'],
        ]);

        if ($approve) {
            $column = $row['type'] === 'identity' ? 'identity_verified_at' : 'business_verified_at';
            model(UserModel::class)->update((int) $row['user_id'], [$column => now_db()]);
        }

        // Minimización de datos: el documento se elimina una vez resuelta la revisión.
        if (! empty($row['evidence_media_id'])) {
            $evidence = model(\App\Models\MediaAssetModel::class)->find((int) $row['evidence_media_id']);
            if ($evidence !== null) {
                service('images')->deleteAsset($evidence);
            }
        }

        service('audit')->log($row['type'] . '_verification_' . ($approve ? 'approved' : 'rejected'), 'user', (int) $row['user_id'], [], [], ['verification_id' => $verificationId], $adminId);
        service('notifications')->notify((int) $row['user_id'], 'verification', [
            'title' => $approve ? 'Verificación aprobada' : 'Verificación rechazada',
            'body'  => $approve ? 'Ya tienes tu insignia de verificación visible en tu perfil.' : ($note ?: 'No pudimos validar tu documentación. Puedes volver a intentarlo.'),
            'url'   => site_url('cuenta/verificacion'),
        ]);

        return true;
    }

    // ------------------------------------------------------------------
    // Recuperación de contraseña
    // ------------------------------------------------------------------

    /**
     * Genera un enlace de recuperación. Devuelve null si se superó el límite.
     */
    public function createPasswordReset(User $user): ?string
    {
        if ($this->recentCount($user->id, 'password_reset', 3600) >= 5) {
            return null;
        }

        $this->cancelPending($user->id, 'password_reset');

        return $this->createToken($user->id, 'password_reset', $user->email, $this->config()->resetTokenMinutes * 60);
    }

    /**
     * @return array<string, mixed>|null fila de verificación válida (aún no consumida)
     */
    public function findPasswordReset(string $token): ?array
    {
        return $this->findByToken('password_reset', $token);
    }

    public function consumePasswordReset(int $verificationId): void
    {
        model(UserVerificationModel::class)->update($verificationId, ['status' => 'verified', 'verified_at' => now_db()]);
    }

    // ------------------------------------------------------------------
    // Internos
    // ------------------------------------------------------------------

    private function createToken(int $userId, string $type, string $target, int $ttlSeconds): string
    {
        $token = bin2hex(random_bytes(32));

        model(UserVerificationModel::class)->insert([
            'user_id'    => $userId,
            'type'       => $type,
            'target'     => $target,
            'token_hash' => hash('sha256', $token),
            'status'     => 'pending',
            'expires_at' => now_db($ttlSeconds),
            'ip'         => client_ip(),
        ]);

        return $token;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findByToken(string $type, string $token): ?array
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        $row = model(UserVerificationModel::class)
            ->where(['type' => $type, 'status' => 'pending', 'token_hash' => hash('sha256', $token)])->first();

        if ($row === null || strtotime((string) $row['expires_at']) < time()) {
            return null;
        }

        return $row;
    }

    private function cancelPending(int $userId, string $type): void
    {
        model(UserVerificationModel::class)->where(['user_id' => $userId, 'type' => $type, 'status' => 'pending'])
            ->set(['status' => 'cancelled'])->update();
    }

    private function recentCount(int $userId, string $type, int $seconds): int
    {
        return model(UserVerificationModel::class)->where(['user_id' => $userId, 'type' => $type])
            ->where('created_at >=', now_db(-$seconds))->countAllResults();
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('Encryption')->key);
    }

    private function sms(): SmsGatewayInterface
    {
        return service('sms');
    }

    private function config(): Platform
    {
        return $this->config ?? config(Platform::class);
    }
}
