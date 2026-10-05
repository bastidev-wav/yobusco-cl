<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Entities\User;
use App\Libraries\Totp;
use Tests\Support\AppTestCase;

/**
 * Verificación en dos pasos: TOTP (RFC 6238), activación, códigos de recuperación, inicio de sesión en dos etapas,
 * obligatoriedad para el personal y restablecimiento.
 */
final class MfaTest extends AppTestCase
{
    /** Secreto de prueba de la RFC 6238 ("12345678901234567890" en Base32). */
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    // ---------------------------------------------------------------- TOTP

    public function testRfc6238TestVectors(): void
    {
        foreach ([59 => '94287082', 1111111109 => '07081804', 1111111111 => '14050471', 1234567890 => '89005924', 2000000000 => '69279037', 20000000000 => '65353130'] as $time => $expected) {
            $this->assertSame($expected, Totp::code(self::RFC_SECRET, $time, 8), "T={$time}");
        }

        $this->assertSame('287082', Totp::code(self::RFC_SECRET, 59), 'Con 6 dígitos (lo que usan las apps) es el sufijo.');
    }

    public function testBase32RoundTripsAndRejectsGarbage(): void
    {
        $this->assertSame('12345678901234567890', Totp::base32Decode(self::RFC_SECRET));
        $this->assertSame(self::RFC_SECRET, Totp::base32Encode('12345678901234567890'));

        foreach (['', '1', 'abc!', 'GEZD GNBV-GY3T'] as $text) {
            $decoded = Totp::base32Decode($text);
            $text === 'GEZD GNBV-GY3T' ? $this->assertNotNull($decoded, 'Espacios y guiones se ignoran') : $this->assertNull($decoded, $text);
        }

        $secret = Totp::generateSecret();
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret, '160 bits = 32 caracteres Base32');
        $this->assertNotSame($secret, Totp::generateSecret());
    }

    public function testVerifyToleratesClockDriftButNotMore(): void
    {
        $now  = 1700000000;
        $code = Totp::code(self::RFC_SECRET, $now);

        $this->assertNotNull(Totp::verify(self::RFC_SECRET, $code, $now));
        $this->assertNotNull(Totp::verify(self::RFC_SECRET, $code, $now + 30), 'Un periodo después');
        $this->assertNotNull(Totp::verify(self::RFC_SECRET, $code, $now - 30), 'Un periodo antes');
        $this->assertNull(Totp::verify(self::RFC_SECRET, $code, $now + 90), 'Tres periodos después: no');
        $this->assertNotNull(Totp::verify(self::RFC_SECRET, substr($code, 0, 3) . ' ' . substr($code, 3), $now), 'Los espacios se ignoran');
    }

    public function testVerifyRejectsMalformedCodesAndReusedPeriods(): void
    {
        $now  = 1700000000;
        $code = Totp::code(self::RFC_SECRET, $now);
        $step = Totp::verify(self::RFC_SECRET, $code, $now);

        foreach (['', '12345', '1234567', 'abcdef', '12 34', "123456'; DROP TABLE users;--"] as $bad) {
            $this->assertNull(Totp::verify(self::RFC_SECRET, $bad, $now), $bad);
        }
        $this->assertNull(Totp::verify(self::RFC_SECRET, $code, $now, 1, $step), 'Un periodo ya usado no sirve otra vez.');
        $this->assertNull(Totp::verify('no-es-base32!', $code, $now));
    }

    public function testProvisioningUriHasWhatAuthenticatorAppsExpect(): void
    {
        $uri = Totp::uri('ABCDEFGH', 'ana@example.test', 'YoBusco');

        $this->assertStringStartsWith('otpauth://totp/YoBusco:ana%40example.test?', $uri);
        $this->assertStringContainsString('secret=ABCDEFGH', $uri);
        $this->assertStringContainsString('issuer=YoBusco', $uri);
        $this->assertStringContainsString('digits=6', $uri);
        $this->assertStringContainsString('period=30', $uri);
    }

    // ---------------------------------------------------------------- Activación

    /** Usuario con 2FA activa: devuelve [usuario, secreto, códigos de recuperación]. */
    private function enrolled(string $role = 'USER'): array
    {
        $user  = $this->makeUser([], $role);
        $setup = service('mfa')->beginSetup($user);
        $done  = service('mfa')->confirmSetup($user, Totp::code($setup['secret'], time()));
        $this->assertTrue($done['ok']);

        return [$user, $setup['secret'], $done['recovery']];
    }

    /** Un código válido que NO es el último usado (el siguiente periodo, dentro de la tolerancia). */
    private function nextCode(string $secret): string
    {
        return Totp::code($secret, time() + 30);
    }

    public function testSetupShowsAQrAndStoresTheSecretEncrypted(): void
    {
        $user  = $this->makeUser();
        $setup = service('mfa')->beginSetup($user);

        $this->assertStringContainsString('<svg', $setup['qr']);
        $this->assertStringNotContainsString('<?xml', $setup['qr']);
        $this->assertStringContainsString('otpauth://totp/', $setup['uri']);
        $this->assertFalse(service('mfa')->isEnabled($user->id), 'Hasta confirmar con un código no está activa.');

        $stored = (string) db_connect()->table('user_mfa')->where('user_id', $user->id)->get()->getRow('secret_encrypted');
        $this->assertNotEmpty($stored);
        $this->assertStringNotContainsString($setup['secret'], $stored, 'El secreto nunca se guarda en claro.');
        $this->assertSame($setup['secret'], service('mfa')->beginSetup($user)['secret'], 'Recargar la página conserva el mismo secreto (el QR ya escaneado sigue valiendo).');
    }

    public function testActivationNeedsARealCodeAndHandsOutRecoveryCodesOnce(): void
    {
        $user  = $this->makeUser();
        $setup = service('mfa')->beginSetup($user);

        $this->assertFalse(service('mfa')->confirmSetup($user, '000000')['ok']);
        $this->assertFalse(service('mfa')->isEnabled($user->id));

        $done = service('mfa')->confirmSetup($user, Totp::code($setup['secret'], time()));

        $this->assertTrue($done['ok']);
        $this->assertTrue(service('mfa')->isEnabled($user->id));
        $this->assertCount(10, $done['recovery']);
        $this->assertCount(10, array_unique($done['recovery']));
        $this->assertMatchesRegularExpression('/^[a-z2-9]{5}-[a-z2-9]{5}$/', $done['recovery'][0]);
        $this->assertSame(10, service('mfa')->recoveryCodesLeft($user->id));
        $this->assertNull(service('mfa')->beginSetup($user), 'Ya activa: no hay nada que configurar.');

        $raw = (string) db_connect()->table('user_mfa')->where('user_id', $user->id)->get()->getRow('recovery_codes');
        foreach ($done['recovery'] as $code) {
            $this->assertStringNotContainsString(str_replace('-', '', $code), $raw, 'Los códigos de recuperación solo se guardan como hash.');
        }
        $this->assertSame(1, db_connect()->table('audit_logs')->where(['action' => 'mfa_enabled', 'entity_id' => $user->id])->countAllResults());
        $this->assertSame('security_alert', \App\Services\MailService::$sent[array_key_last(\App\Services\MailService::$sent)]['template']);
    }

    // ---------------------------------------------------------------- Verificación

    public function testACodeWorksOnlyOnce(): void
    {
        [$user, $secret] = $this->enrolled();
        $code = $this->nextCode($secret);

        $this->assertTrue(service('mfa')->verify($user->id, $code));
        $this->assertFalse(service('mfa')->verify($user->id, $code), 'Reutilizar el mismo código (aunque siga vigente) se rechaza.');
    }

    public function testTheActivationCodeCannotBeReplayedToLogIn(): void
    {
        $user   = $this->makeUser();
        $setup  = service('mfa')->beginSetup($user);
        $code   = Totp::code($setup['secret'], time());
        service('mfa')->confirmSetup($user, $code);

        $this->assertFalse(service('mfa')->verify($user->id, $code));
    }

    public function testRecoveryCodesWorkOnceInAnyFormat(): void
    {
        [$user,, $recovery] = $this->enrolled();

        $this->assertTrue(service('mfa')->verify($user->id, strtoupper($recovery[0])), 'Mayúsculas');
        $this->assertFalse(service('mfa')->verify($user->id, $recovery[0]), 'Ya usado');
        $this->assertTrue(service('mfa')->verify($user->id, str_replace('-', ' ', $recovery[1])), 'Con espacio en vez de guion');
        $this->assertSame(8, service('mfa')->recoveryCodesLeft($user->id));
        $this->assertFalse(service('mfa')->verify($user->id, 'aaaaa-aaaaa'));
    }

    public function testRepeatedWrongCodesLockTheAccountEvenForTheRightCode(): void
    {
        [$user, $secret] = $this->enrolled();

        for ($i = 0; $i < platform()->maxLoginAttempts; $i++) {
            $this->assertFalse(service('mfa')->verify($user->id, '00000' . $i));
        }

        $this->assertTrue(service('mfa')->lockedOut($user->id));
        $this->assertFalse(service('mfa')->verify($user->id, $this->nextCode($secret)), 'Bloqueada: ni el código correcto sirve.');
    }

    public function testOneUsersCodeNeverWorksForAnother(): void
    {
        [$a, $secretA] = $this->enrolled();
        [$b]           = $this->enrolled();

        $this->assertFalse(service('mfa')->verify($b->id, $this->nextCode($secretA)));
        $this->assertSame($a->id === $b->id, false);
    }

    // ---------------------------------------------------------------- Inicio de sesión en dos etapas

    public function testPasswordLoginStopsAtTheSecondFactor(): void
    {
        [$user, $secret] = $this->enrolled();

        $result = service('auth')->attempt($user->email, 'Clave-Segura-2026');

        $this->assertFalse($result['ok']);
        $this->assertSame('mfa_required', $result['error']);
        $this->assertNull(session()->get('user_id'), 'Sin el segundo factor no hay sesión.');
        $this->assertSame($user->id, service('auth')->pendingMfa()?->id);

        $bad = service('auth')->completeMfa('123456');
        $this->assertFalse($bad['ok']);
        $this->assertNull(session()->get('user_id'));

        $ok = service('auth')->completeMfa($this->nextCode($secret));
        $this->assertTrue($ok['ok']);
        $this->assertSame($user->id, (int) session()->get('user_id'));
        $this->assertNull(service('auth')->pendingMfa(), 'El ingreso pendiente se consume.');
        $this->assertSame(1, db_connect()->table('audit_logs')->where(['action' => 'login', 'entity_id' => $user->id])->like('metadata', 'password+mfa')->countAllResults());
    }

    public function testAWrongPasswordNeverReachesTheSecondFactor(): void
    {
        [$user] = $this->enrolled();

        $this->assertSame('invalid', service('auth')->attempt($user->email, 'incorrecta-123')['error']);
        $this->assertNull(service('auth')->pendingMfa());
    }

    public function testSocialLoginAlsoNeedsTheSecondFactor(): void
    {
        [$user, $secret] = $this->enrolled();

        $this->assertFalse(service('auth')->loginUser($user, false, 'google'));
        $this->assertNull(session()->get('user_id'));
        $this->assertTrue(service('auth')->completeMfa($this->nextCode($secret))['ok']);
        $this->assertSame($user->id, (int) session()->get('user_id'));
    }

    public function testAnExpiredPendingLoginCannotBeCompleted(): void
    {
        [$user, $secret] = $this->enrolled();
        service('auth')->attempt($user->email, 'Clave-Segura-2026');

        $pending            = session()->get('mfa_pending');
        $pending['expires'] = time() - 1;
        session()->set('mfa_pending', $pending);

        $this->assertNull(service('auth')->pendingMfa());
        $this->assertSame('expired', service('auth')->completeMfa($this->nextCode($secret))['error']);
        $this->assertNull(session()->get('user_id'));
    }

    public function testAccountsWithoutTwoFactorLogInAsBefore(): void
    {
        $user = $this->makeUser();

        $this->assertTrue(service('auth')->attempt($user->email, 'Clave-Segura-2026')['ok']);
        $this->assertSame($user->id, (int) session()->get('user_id'));
    }

    // ---------------------------------------------------------------- Personal del panel

    public function testStaffMustHaveItWhenTheSettingIsOn(): void
    {
        $admin = $this->makeUser([], 'ADMIN');
        $user  = $this->makeUser();

        service('settings')->set('security.require_2fa_staff', false);
        $this->assertFalse(service('mfa')->requiredFor($admin));

        service('settings')->set('security.require_2fa_staff', true);
        $this->assertTrue(service('mfa')->requiredFor($admin));
        $this->assertTrue(service('mfa')->requiredFor($this->makeUser([], 'MODERATOR')));
        $this->assertFalse(service('mfa')->requiredFor($user), 'Los usuarios comunes no están obligados.');
    }

    public function testRequiredStaffCannotTurnItOff(): void
    {
        service('settings')->set('security.require_2fa_staff', true);
        [$admin, $secret] = $this->enrolled('ADMIN');

        $result = service('mfa')->disable($admin, 'Clave-Segura-2026', $this->nextCode($secret));

        $this->assertFalse($result['ok']);
        $this->assertTrue(service('mfa')->isEnabled($admin->id));
    }

    public function testDisablingNeedsPasswordAndACode(): void
    {
        service('settings')->set('security.require_2fa_staff', true);
        [$user, $secret] = $this->enrolled();   // usuario común: puede desactivarla

        $this->assertFalse(service('mfa')->disable($user, 'mala-clave', $this->nextCode($secret))['ok'], 'Contraseña incorrecta');
        $this->assertFalse(service('mfa')->disable($user, 'Clave-Segura-2026', '000000')['ok'], 'Código incorrecto');
        $this->assertTrue(service('mfa')->isEnabled($user->id));

        $this->assertTrue(service('mfa')->disable($user, 'Clave-Segura-2026', $this->nextCode($secret))['ok']);
        $this->assertFalse(service('mfa')->isEnabled($user->id));
        $this->assertSame(1, db_connect()->table('audit_logs')->where(['action' => 'mfa_disabled', 'entity_id' => $user->id])->countAllResults());
    }

    public function testRegeneratingRecoveryCodesInvalidatesTheOldOnes(): void
    {
        [$user, $secret, $old] = $this->enrolled();

        $this->assertFalse(service('mfa')->regenerateRecoveryCodes($user, 'Clave-Segura-2026', '000000')['ok']);
        $new = service('mfa')->regenerateRecoveryCodes($user, 'Clave-Segura-2026', $this->nextCode($secret));

        $this->assertTrue($new['ok']);
        $this->assertCount(10, $new['recovery']);
        $this->assertFalse(service('mfa')->verify($user->id, $old[0]), 'Los códigos anteriores ya no sirven.');
        $this->assertTrue(service('mfa')->verify($user->id, $new['recovery'][0]));
    }

    public function testOnlySuperAdminsCanResetSomeoneElsesTwoFactor(): void
    {
        [$target] = $this->enrolled();
        $admin    = $this->makeUser([], 'ADMIN');
        $super    = $this->makeUser([], 'SUPER_ADMIN');

        $this->assertFalse(service('mfa')->adminReset($target->id, $admin->id), 'ADMIN no tiene roles.assign_admin');
        $this->assertFalse(service('mfa')->adminReset($target->id, $this->makeUser()->id));
        $this->assertTrue(service('mfa')->isEnabled($target->id));

        $this->assertTrue(service('mfa')->adminReset($target->id, $super->id));
        $this->assertFalse(service('mfa')->isEnabled($target->id));
        $this->assertSame(1, db_connect()->table('audit_logs')->where(['action' => 'mfa_reset_by_admin', 'entity_id' => $target->id])->countAllResults());
        $this->assertTrue(service('auth')->attempt($target->email, 'Clave-Segura-2026')['ok'], 'Sin 2FA vuelve a entrar solo con la contraseña.');
    }

    public function testTheResetCommandRemovesTheFactorAndIsAudited(): void
    {
        [$user] = $this->enrolled();

        command('app:reset-2fa ' . $user->email);

        $this->assertFalse(service('mfa')->isEnabled($user->id));
        $this->assertSame(1, db_connect()->table('audit_logs')->where(['action' => 'mfa_reset_by_admin', 'entity_id' => $user->id])->like('metadata', 'cli')->countAllResults());
    }
}
