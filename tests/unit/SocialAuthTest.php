<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Auth\FacebookOAuthProvider;
use App\Services\Auth\GoogleOAuthProvider;
use App\Services\Auth\MissingEmailException;
use App\Services\Auth\SocialAuthService;
use CodeIgniter\Config\Services;
use Config\OAuth;
use Tests\Support\AppTestCase;
use Tests\Support\FakeHttpClient;

/**
 * Login social (Google y Facebook): construcción de URLs, intercambio de código y reglas de vinculación de cuentas.
 */
final class SocialAuthTest extends AppTestCase
{
    /** Config sin credenciales: el `.env` real de quien corre los tests (p. ej. Google) no debe influir. */
    private function blank(): OAuth
    {
        $config = new OAuth();
        $config->googleClientId = $config->googleClientSecret = $config->facebookAppId = $config->facebookAppSecret = '';

        return $config;
    }

    private function oauth(): OAuth
    {
        $config = $this->blank();
        $config->googleClientId       = 'google-id';
        $config->googleClientSecret   = 'google-secret';
        $config->facebookAppId        = 'fb-app-id';
        $config->facebookAppSecret    = 'fb-app-secret';

        return $config;
    }

    private function fakeHttp(): FakeHttpClient
    {
        $fake = new FakeHttpClient();
        Services::injectMock('curlrequest', $fake);

        return $fake;
    }

    protected function tearDown(): void
    {
        Services::reset();
        parent::tearDown();
    }

    // ---------------------------------------------------------------- Configuración

    public function testProvidersAreOnlyEnabledWithCredentials(): void
    {
        $empty = $this->blank();
        $this->assertFalse($empty->googleEnabled());
        $this->assertFalse($empty->facebookEnabled());
        $this->assertFalse((new FacebookOAuthProvider($empty))->isConfigured());

        $full = $this->oauth();
        $this->assertTrue($full->googleEnabled());
        $this->assertTrue($full->facebookEnabled());

        $half = $this->blank();
        $half->facebookAppId = 'solo-id';
        $this->assertFalse($half->facebookEnabled(), 'Sin secreto no se activa.');
    }

    public function testAppleIsNoLongerAnOption(): void
    {
        $this->assertFalse(property_exists(OAuth::class, 'appleClientId'));
        $this->assertFalse(method_exists(OAuth::class, 'appleEnabled'));
    }

    public function testAuthorizationUrls(): void
    {
        $facebook = (new FacebookOAuthProvider($this->oauth()))->authorizationUrl('estado123', 'http://localhost:8090/auth/facebook/callback');
        parse_str((string) parse_url($facebook, PHP_URL_QUERY), $q);

        $this->assertStringStartsWith('https://www.facebook.com/', $facebook);
        $this->assertSame('fb-app-id', $q['client_id']);
        $this->assertSame('estado123', $q['state']);
        $this->assertSame('http://localhost:8090/auth/facebook/callback', $q['redirect_uri']);
        $this->assertSame('public_profile,email', $q['scope']);
        $this->assertStringNotContainsString('fb-app-secret', $facebook, 'El secreto nunca viaja en la URL del navegador.');

        $google = (new GoogleOAuthProvider($this->oauth()))->authorizationUrl('estado456', 'http://localhost:8090/auth/google/callback');
        $this->assertStringStartsWith('https://accounts.google.com/', $google);
        $this->assertStringNotContainsString('google-secret', $google);
    }

    // ---------------------------------------------------------------- Facebook: intercambio de código

    public function testFacebookProfileIsFetchedWithAppSecretProof(): void
    {
        $http = $this->fakeHttp()
            ->queue(200, ['access_token' => 'token-abc', 'token_type' => 'bearer'])
            ->queue(200, ['id' => '10001', 'first_name' => 'Bastián', 'last_name' => 'Campos', 'name' => 'Bastián Campos', 'email' => 'Bastian@Example.Test']);

        $profile = (new FacebookOAuthProvider($this->oauth()))->fetchProfile('codigo', 'http://localhost:8090/auth/facebook/callback');

        $this->assertSame(['id' => '10001', 'email' => 'bastian@example.test', 'email_verified' => true, 'first_name' => 'Bastián', 'last_name' => 'Campos'], $profile);
        $this->assertSame('codigo', $http->calls[0]['options']['query']['code']);
        $this->assertSame(hash_hmac('sha256', 'token-abc', 'fb-app-secret'), $http->calls[1]['options']['query']['appsecret_proof']);
    }

    public function testFacebookRejectsFailedExchangeAndMissingEmail(): void
    {
        $provider = new FacebookOAuthProvider($this->oauth());

        $this->fakeHttp()->queue(400, ['error' => ['message' => 'Invalid code']]);
        try {
            $provider->fetchProfile('mala', 'x');
            $this->fail('Debió fallar con un código inválido.');
        } catch (\RuntimeException $e) {
            $this->assertNotInstanceOf(MissingEmailException::class, $e);
        }

        $this->fakeHttp()->queue(200, ['access_token' => 't'])->queue(200, ['id' => '1', 'first_name' => 'Sin', 'last_name' => 'Correo']);
        $this->expectException(MissingEmailException::class);
        $provider->fetchProfile('codigo', 'x');
    }

    // ---------------------------------------------------------------- Vinculación de cuentas

    /** @return array{id: string, email: string, email_verified: bool, first_name: string, last_name: string} */
    private function profile(string $email, string $id = 'p-1', bool $verified = true): array
    {
        return ['id' => $id, 'email' => $email, 'email_verified' => $verified, 'first_name' => 'Ana', 'last_name' => 'Pérez'];
    }

    public function testNewSocialUserGetsAVerifiedAccountWithoutPasswordAndConsents(): void
    {
        $result = (new SocialAuthService())->loginOrRegister('facebook', $this->profile('nueva@example.test'));

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['created']);
        $user = $result['user'];
        $this->assertTrue($user->isEmailVerified());
        $this->assertFalse($user->hasPassword(), 'Una cuenta social no tiene contraseña local hasta que la defina.');
        $this->assertSame('USER', $user->roleCode());
        $this->assertSame(1, db_connect()->table('social_accounts')->where(['user_id' => $user->id, 'provider' => 'facebook'])->countAllResults());
        $this->assertSame(2, db_connect()->table('user_consents')->where('user_id', $user->id)->whereIn('consent_type', ['terms', 'privacy'])->countAllResults());
        $this->assertNotNull(db_connect()->table('credits')->where('user_id', $user->id)->get()->getRowArray());
        $this->assertNotNull(db_connect()->table('user_profiles')->where('user_id', $user->id)->get()->getRowArray());
    }

    public function testReturningSocialUserLogsInToTheSameAccount(): void
    {
        $svc   = new SocialAuthService();
        $first = $svc->loginOrRegister('google', $this->profile('vuelve@example.test', 'g-1'));
        $again = $svc->loginOrRegister('google', $this->profile('vuelve@example.test', 'g-1'));

        $this->assertFalse($again['created']);
        $this->assertSame($first['user']->id, $again['user']->id);
        $this->assertSame(1, db_connect()->table('users')->where('email', 'vuelve@example.test')->countAllResults());
    }

    public function testSocialLoginLinksToAnExistingVerifiedAccountByEmail(): void
    {
        $existing = $this->makeUser(['email' => 'existente@example.test']);

        $result = (new SocialAuthService())->loginOrRegister('facebook', $this->profile('existente@example.test', 'fb-9'));

        $this->assertTrue($result['ok']);
        $this->assertFalse($result['created']);
        $this->assertSame($existing->id, $result['user']->id);
        $this->assertTrue(service('auth')->attempt('existente@example.test', 'Clave-Segura-2026')['ok'], 'Su contraseña local sigue funcionando.');
    }

    public function testUnverifiedProviderEmailNeverLinksOrCreatesAnAccount(): void
    {
        $this->makeUser(['email' => 'victima@example.test']);

        $link  = (new SocialAuthService())->loginOrRegister('facebook', $this->profile('victima@example.test', 'x-1', false));
        $fresh = (new SocialAuthService())->loginOrRegister('facebook', $this->profile('otra@example.test', 'x-2', false));

        $this->assertFalse($link['ok']);
        $this->assertFalse($fresh['ok']);
        $this->assertSame(0, db_connect()->table('social_accounts')->countAllResults());
    }

    public function testPreHijackingIsBlocked(): void
    {
        // Un atacante registró el correo de la víctima con su propia contraseña y nunca lo verificó.
        $this->makeUser(['email' => 'victima@example.test', 'email_verified_at' => null, 'password' => 'Clave-Del-Atacante-1']);

        $result = (new SocialAuthService())->loginOrRegister('facebook', $this->profile('victima@example.test', 'fb-victima'));

        $this->assertFalse($result['ok'], 'No se entrega la cuenta preexistente (con contraseña ajena) al proveedor social.');
        $this->assertSame(0, db_connect()->table('social_accounts')->countAllResults());
    }

    public function testSuspendedAccountsCannotUseSocialLogin(): void
    {
        $this->makeUser(['email' => 'suspendida@example.test', 'status' => 'suspended']);

        $result = (new SocialAuthService())->loginOrRegister('google', $this->profile('suspendida@example.test', 'g-susp'));

        $this->assertFalse($result['ok']);
    }

    public function testSameProviderIdentityCannotBeLinkedToTwoUsers(): void
    {
        $svc = new SocialAuthService();
        $a   = $svc->loginOrRegister('facebook', $this->profile('a@example.test', 'mismo-id'));
        $b   = $svc->loginOrRegister('facebook', $this->profile('b@example.test', 'mismo-id'));

        // La identidad ya pertenece a "a": quien entra con ese id siempre cae en la cuenta "a".
        $this->assertSame($a['user']->id, $b['user']->id);
    }
}
