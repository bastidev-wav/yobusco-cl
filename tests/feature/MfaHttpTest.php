<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\User;
use App\Libraries\Totp;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Tests\Support\AppTestCase;

/**
 * Verificación en dos pasos por HTTP: inicio de sesión en dos etapas, páginas de configuración y obligatoriedad
 * para quien entra al panel de administración.
 */
final class MfaHttpTest extends AppTestCase
{
    use FeatureTestTrait;

    private const CSRF = 'c1d2e3f4a5b60718293a4b5c6d7e8f90';

    private function session(?User $user = null, array $extra = []): void
    {
        $this->withSession(($user === null ? [] : ['user_id' => $user->id, 'auth_at' => time() + 1]) + $extra + ['csrf_test_name' => self::CSRF]);
        Services::resetSingle('auth');
        Services::resetSingle('security');
    }

    private function httpStatus(string $method, string $uri, array $params = []): int
    {
        try {
            return (int) $this->call($method, $uri, $params)->response()->getStatusCode();
        } catch (PageNotFoundException) {
            return 404;
        } catch (SecurityException) {
            return 403;
        }
    }

    private function submit(string $uri, array $params = []): TestResponse
    {
        return $this->call('post', $uri, $params + ['csrf_test_name' => self::CSRF]);
    }

    private function raw(TestResponse $response): string
    {
        return html_entity_decode((string) $response->response()->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** @return array{0: User, 1: string} usuario con 2FA activa y su secreto */
    private function enrolled(string $role = 'USER'): array
    {
        $user  = $this->makeUser([], $role);
        $setup = service('mfa')->beginSetup($user);
        $this->assertTrue(service('mfa')->confirmSetup($user, Totp::code($setup['secret'], time()))['ok']);

        return [$user, $setup['secret']];
    }

    // ---------------------------------------------------------------- Inicio de sesión

    public function testPasswordLoginRedirectsToTheVerificationStepWithoutCreatingASession(): void
    {
        [$user] = $this->enrolled();

        $this->session();
        $response = $this->submit('/ingresar', ['email' => $user->email, 'password' => 'Clave-Segura-2026']);

        $this->assertTrue($response->isRedirect());
        $this->assertStringContainsString('/ingresar/verificacion', (string) $response->getRedirectUrl());
        $this->assertNull(session()->get('user_id'));
        $this->assertNotNull(session()->get('mfa_pending'));
    }

    public function testCorrectCodeCompletesTheLoginAndGoesBackToWhereTheUserWas(): void
    {
        [$user, $secret] = $this->enrolled();
        $pending = ['user_id' => $user->id, 'remember' => false, 'method' => 'password', 'expires' => time() + 300];

        $this->session(null, ['mfa_pending' => $pending, 'mfa_back' => '/cuenta/plan']);
        $response = $this->submit('/ingresar/verificacion', ['code' => Totp::code($secret, time() + 30)]);

        $this->assertTrue($response->isRedirect());
        $this->assertStringContainsString('/cuenta/plan', (string) $response->getRedirectUrl());
        $this->assertSame($user->id, (int) session()->get('user_id'));
    }

    public function testWrongCodeKeepsTheUserOutAndCanBeRetried(): void
    {
        [$user] = $this->enrolled();
        $pending = ['user_id' => $user->id, 'remember' => false, 'method' => 'password', 'expires' => time() + 300];

        $this->session(null, ['mfa_pending' => $pending]);
        $response = $this->submit('/ingresar/verificacion', ['code' => '000000']);

        $this->assertTrue($response->isRedirect());
        $this->assertNull(session()->get('user_id'));
        $this->assertNotNull(session()->get('mfa_pending'), 'Puede volver a intentarlo.');
    }

    public function testTheVerificationPageNeedsAPendingLogin(): void
    {
        $this->session();
        $response = $this->get('/ingresar/verificacion');

        $this->assertTrue($response->isRedirect());
        $this->assertStringContainsString('/ingresar', (string) $response->getRedirectUrl());

        [$user] = $this->enrolled();
        $this->session(null, ['mfa_pending' => ['user_id' => $user->id, 'remember' => false, 'method' => 'password', 'expires' => time() + 300]]);
        $this->assertStringContainsString('Verificación en dos pasos', $this->raw($this->get('/ingresar/verificacion')));
    }

    public function testFiveWrongCodesLockTheVerificationAndDropThePendingLogin(): void
    {
        [$user, $secret] = $this->enrolled();
        $pending = ['user_id' => $user->id, 'remember' => false, 'method' => 'password', 'expires' => time() + 300];

        for ($i = 0; $i < platform()->maxLoginAttempts; $i++) {
            $this->session(null, ['mfa_pending' => $pending]);
            $this->submit('/ingresar/verificacion', ['code' => '11111' . $i]);
        }

        $this->session(null, ['mfa_pending' => $pending]);
        $this->submit('/ingresar/verificacion', ['code' => Totp::code($secret, time() + 30)]);

        $this->assertNull(session()->get('user_id'), 'Bloqueado: ni el código correcto entra.');
    }

    // ---------------------------------------------------------------- Panel de administración

    public function testStaffWithoutTwoFactorIsSentToSetItUpBeforeEnteringTheAdminPanel(): void
    {
        service('settings')->set('security.require_2fa_staff', true);
        $admin = $this->makeUser([], 'ADMIN');

        $this->session($admin);
        $response = $this->get('/admin');

        $this->assertTrue($response->isRedirect());
        $this->assertStringContainsString('/cuenta/seguridad/2fa', (string) $response->getRedirectUrl());

        $this->session($admin);
        $this->withHeaders(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);
        $this->assertSame(403, $this->httpStatus('get', '/admin'));
    }

    public function testStaffWithTwoFactorEntersTheAdminPanel(): void
    {
        service('settings')->set('security.require_2fa_staff', true);
        [$admin] = $this->enrolled('ADMIN');

        $this->session($admin);
        $this->assertSame(200, $this->httpStatus('get', '/admin'));
    }

    public function testTheRequirementCanBeSwitchedOff(): void
    {
        service('settings')->set('security.require_2fa_staff', false);

        $this->session($this->makeUser([], 'ADMIN'));
        $this->assertSame(200, $this->httpStatus('get', '/admin'));
    }

    public function testRegularUsersAreNeverForcedIntoTwoFactor(): void
    {
        service('settings')->set('security.require_2fa_staff', true);

        $this->session($this->makeUser());
        $this->assertSame(200, $this->httpStatus('get', '/cuenta'));
    }

    // ---------------------------------------------------------------- Configuración del usuario

    public function testSetupPageShowsTheQrAndTheManualKey(): void
    {
        $user = $this->makeUser();

        $this->session($user);
        $html = $this->raw($this->get('/cuenta/seguridad/2fa'));
        $secret = service('mfa')->beginSetup($user)['secret'];

        $this->assertStringContainsString('<svg', $html);
        $this->assertStringContainsString(implode(' ', str_split($secret, 4)), $html, 'Clave manual agrupada de a 4.');
        $this->assertStringContainsString('name="code"', $html);
    }

    public function testEnablingOverHttpNeedsAValidCode(): void
    {
        $user   = $this->makeUser();
        $secret = service('mfa')->beginSetup($user)['secret'];

        $this->session($user);
        $this->submit('/cuenta/seguridad/2fa/activar', ['code' => '000000']);
        $this->assertFalse(service('mfa')->isEnabled($user->id));

        $this->session($user);
        $response = $this->submit('/cuenta/seguridad/2fa/activar', ['code' => Totp::code($secret, time())]);
        $this->assertTrue($response->isRedirect());
        $this->assertTrue(service('mfa')->isEnabled($user->id));
    }

    public function testSecurityPageShowsTheStatusAndLinksToTheSetup(): void
    {
        $user = $this->makeUser();

        $this->session($user);
        $html = $this->raw($this->get('/cuenta/seguridad'));

        $this->assertStringContainsString('Verificación en dos pasos', $html);
        $this->assertStringContainsString('/cuenta/seguridad/2fa', $html);
    }

    public function testTwoFactorPostsNeedTheCsrfToken(): void
    {
        $this->session($this->makeUser());

        $this->assertSame(403, $this->httpStatus('post', '/cuenta/seguridad/2fa/activar', ['code' => '123456']));
        $this->assertSame(403, $this->httpStatus('post', '/ingresar/verificacion', ['code' => '123456']));
    }

    // ---------------------------------------------------------------- Restablecer desde el panel

    public function testOnlySuperAdminsCanResetFromTheAdminPanel(): void
    {
        [$target] = $this->enrolled();

        $this->session($this->makeUser([], 'ADMIN'));
        $this->assertContains($this->httpStatus('post', '/admin/usuarios/' . $target->id . '/mfa/restablecer', ['csrf_test_name' => self::CSRF]), [302, 403]);
        $this->assertTrue(service('mfa')->isEnabled($target->id));

        $this->session($this->makeUser([], 'SUPER_ADMIN'));
        $this->submit('/admin/usuarios/' . $target->id . '/mfa/restablecer');
        $this->assertFalse(service('mfa')->isEnabled($target->id));
    }
}
