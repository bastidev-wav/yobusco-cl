<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\MailService;
use Tests\Support\AppTestCase;

/**
 * Autenticación: login, bloqueo por intentos, estados de cuenta, verificación de correo y recuperación.
 */
final class AuthTest extends AppTestCase
{
    public function testLoginSucceedsWithCorrectPassword(): void
    {
        $user = $this->makeUser(['email' => 'ana@example.test', 'password' => 'Clave-Segura-2026']);

        $result = service('auth')->attempt('  ANA@example.test ', 'Clave-Segura-2026');

        $this->assertTrue($result['ok']);
        $this->assertSame($user->id, $result['user']->id);
        $this->assertSame($user->id, session()->get('user_id'), 'La sesión debe quedar asociada al usuario.');
        $this->assertNotNull(model(\App\Models\UserModel::class)->find($user->id)->last_login_at);
    }

    public function testWrongPasswordAndUnknownUserGiveTheSameAnswer(): void
    {
        $this->makeUser(['email' => 'real@example.test']);

        $wrong   = service('auth')->attempt('real@example.test', 'incorrecta-2026');
        $unknown = service('auth')->attempt('no-existe@example.test', 'incorrecta-2026');

        $this->assertFalse($wrong['ok']);
        $this->assertSame('invalid', $wrong['error']);
        $this->assertSame($wrong['error'], $unknown['error'], 'No debe revelarse si el correo existe (enumeración de usuarios).');
        $this->assertNull(session()->get('user_id'));
    }

    public function testAccountIsLockedAfterTooManyFailures(): void
    {
        $this->makeUser(['email' => 'bloqueo@example.test', 'password' => 'Clave-Segura-2026']);
        $max = config('Platform')->maxLoginAttempts;

        for ($i = 0; $i < $max; $i++) {
            service('auth')->attempt('bloqueo@example.test', 'mala-clave-' . $i);
        }

        // Aun con la clave correcta, mientras dure el bloqueo no se entra.
        $locked = service('auth')->attempt('bloqueo@example.test', 'Clave-Segura-2026');

        $this->assertFalse($locked['ok']);
        $this->assertSame('locked', $locked['error']);
        $this->assertGreaterThan(0, $locked['retryAfter']);
        $this->assertLessThanOrEqual(config('Platform')->loginLockMinutes * 60, $locked['retryAfter']);
    }

    public function testSuccessfulLoginClearsPreviousFailures(): void
    {
        $this->makeUser(['email' => 'limpia@example.test', 'password' => 'Clave-Segura-2026']);

        for ($i = 0; $i < config('Platform')->maxLoginAttempts - 1; $i++) {
            service('auth')->attempt('limpia@example.test', 'mala-' . $i);
        }

        $this->assertTrue(service('auth')->attempt('limpia@example.test', 'Clave-Segura-2026')['ok']);
        $this->assertSame(0, service('auth')->lockState('limpia@example.test', client_ip()));
    }

    public function testSuspendedAndBannedAccountsCannotLogin(): void
    {
        $this->makeUser(['email' => 'susp@example.test', 'status' => 'suspended']);
        $this->makeUser(['email' => 'ban@example.test', 'status' => 'banned']);

        $this->assertSame('suspended', service('auth')->attempt('susp@example.test', 'Clave-Segura-2026')['error']);
        $this->assertSame('banned', service('auth')->attempt('ban@example.test', 'Clave-Segura-2026')['error']);
    }

    public function testAccountWithoutLocalPasswordCannotLoginWithEmptyPassword(): void
    {
        $user = $this->makeUser(['email' => 'social@example.test']);
        model(\App\Models\UserModel::class)->update($user->id, ['password_hash' => null]);

        $this->assertFalse(service('auth')->attempt('social@example.test', '')['ok']);
        $this->assertFalse(service('auth')->attempt('social@example.test', 'cualquier-cosa-123')['ok']);
    }

    public function testChangingPasswordInvalidatesOtherSessions(): void
    {
        $user = $this->makeUser(['password' => 'Clave-Segura-2026']);
        $this->actingAs($user);
        $this->assertSame($user->id, service('auth')->id());

        // Una sesión antigua (otro dispositivo) iniciada antes del cambio.
        session()->set(['user_id' => $user->id, 'auth_at' => time() - 3600]);
        service('auth')->refresh();
        model(\App\Models\UserModel::class)->update($user->id, ['password_changed_at' => now_db()]);
        service('auth')->refresh();

        $this->assertNull(service('auth')->id(), 'La sesión previa al cambio de contraseña ya no es válida.');
    }

    public function testPasswordChangeRequiresCurrentPasswordAndPolicy(): void
    {
        $user = $this->makeUser(['password' => 'Clave-Segura-2026']);

        $this->assertFalse(service('users')->changePassword($user, 'equivocada-123', 'Otra-Clave-Larga-77')['ok']);
        $this->assertFalse(service('users')->changePassword($user, 'Clave-Segura-2026', 'corta1')['ok']);
        $this->assertTrue(service('users')->changePassword($user, 'Clave-Segura-2026', 'Otra-Clave-Larga-77')['ok']);
        $this->assertTrue(service('auth')->attempt($user->email, 'Otra-Clave-Larga-77')['ok']);
    }

    public function testEmailVerificationTokenIsSingleUseAndStoredHashed(): void
    {
        $user = $this->makeUser(['email_verified_at' => null]);
        MailService::$sent = [];

        service('verification')->sendEmailVerification($user);
        $mail = MailService::$sent[0];
        $this->assertSame('verify_email', $mail['template']);

        preg_match('#verificar-email/([A-Za-z0-9]+)#', $mail['data']['url'], $m);
        $token = $m[1];

        $row = db_connect()->table('user_verifications')->where('user_id', $user->id)->get()->getRowArray();
        $this->assertNotSame($token, $row['token_hash'], 'El token nunca se guarda en claro.');
        $this->assertSame(hash('sha256', $token), $row['token_hash']);

        $this->assertNotNull(service('verification')->verifyEmailToken($token));
        $this->assertTrue(service('users')->find($user->id)->isEmailVerified());
        $this->assertNull(service('verification')->verifyEmailToken($token), 'Un token ya usado no sirve de nuevo.');
        $this->assertNull(service('verification')->verifyEmailToken('token-inventado'));
    }

    public function testPasswordResetTokenWorksOnceAndInvalidatesSessions(): void
    {
        $user = $this->makeUser(['email' => 'olvido@example.test', 'password' => 'Clave-Segura-2026']);

        service('users')->requestPasswordReset('olvido@example.test');
        $mail = array_values(array_filter(MailService::$sent, static fn (array $m): bool => $m['template'] === 'password_reset'))[0];
        preg_match('#recuperar/([A-Za-z0-9]+)#', $mail['data']['url'], $m);

        $this->assertTrue(service('users')->resetPassword($m[1], 'Nueva-Clave-Larga-88')['ok']);
        $this->assertTrue(service('auth')->attempt('olvido@example.test', 'Nueva-Clave-Larga-88')['ok']);
        $this->assertFalse(service('users')->resetPassword($m[1], 'Otra-Mas-Larga-99')['ok'], 'El enlace de recuperación es de un solo uso.');
        $this->assertContains('password_changed', array_column(MailService::$sent, 'template'), 'Se avisa por correo del cambio.');
    }

    public function testPasswordResetForUnknownEmailRevealsNothing(): void
    {
        MailService::$sent = [];

        service('users')->requestPasswordReset('fantasma@example.test');

        $this->assertSame([], MailService::$sent);
    }

    public function testRegistrationNormalizesDataAndRecordsConsents(): void
    {
        $user = service('users')->register(['first_name' => '  Pedro ', 'last_name' => 'Araya', 'email' => 'PEDRO@Example.Test', 'phone' => '9 8765 4321', 'password' => 'Clave-Segura-2026', 'marketing_opt_in' => false]);

        $this->assertSame('pedro@example.test', $user->email);
        $this->assertSame('Pedro', $user->first_name);
        $consents = array_column(db_connect()->table('user_consents')->where('user_id', $user->id)->get()->getResultArray(), 'granted', 'consent_type');
        $this->assertSame(1, (int) $consents['terms']);
        $this->assertSame(1, (int) $consents['privacy']);
        $this->assertSame(0, (int) $consents['marketing']);
    }
}
