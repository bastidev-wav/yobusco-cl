<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Services\Auth\FacebookOAuthProvider;
use App\Services\Auth\GoogleOAuthProvider;
use App\Services\Auth\MissingEmailException;
use App\Services\Auth\SocialAuthService;
use App\Services\Auth\SocialProviderInterface;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Config\OAuth;

/**
 * Login social (Google y Facebook) con OAuth2 y `state` anti-CSRF de un solo uso.
 *
 *   GET /auth/{proveedor}            → redirige al proveedor
 *   GET /auth/{proveedor}/callback   → valida el estado, obtiene el perfil e inicia sesión
 */
class Social extends BaseController
{
    public function redirect(string $key): RedirectResponse
    {
        $provider = $this->provider($key);

        if (! $provider->isConfigured()) {
            return redirect()->to(site_url('ingresar'))->with('warning', "El acceso con {$provider->label()} aún no está configurado en este entorno.");
        }

        $state = bin2hex(random_bytes(16));
        session()->set(['oauth_state' => $state, 'oauth_provider' => $key, 'oauth_back' => (string) $this->request->getGet('volver')]);

        return redirect()->to($provider->authorizationUrl($state, site_url("auth/{$key}/callback")));
    }

    public function callback(string $key): RedirectResponse
    {
        $provider = $this->provider($key);
        $state    = (string) session()->get('oauth_state');
        $expected = (string) session()->get('oauth_provider');
        $back     = (string) session()->get('oauth_back');
        session()->remove(['oauth_state', 'oauth_provider', 'oauth_back']);

        $failure = fn (string $message): RedirectResponse => redirect()->to(site_url('ingresar'))->with('error', $message);

        // El usuario canceló o negó permisos en la pantalla del proveedor.
        if ($this->request->getGet('error') !== null) {
            return $failure("Cancelaste el acceso con {$provider->label()}. Puedes intentarlo de nuevo o ingresar con tu correo.");
        }

        if (! $provider->isConfigured() || $state === '' || $expected !== $key || ! hash_equals($state, (string) $this->request->getGet('state'))) {
            return $failure("No pudimos completar el acceso con {$provider->label()}. Intenta nuevamente.");
        }

        try {
            $profile = $provider->fetchProfile((string) $this->request->getGet('code'), site_url("auth/{$key}/callback"));
        } catch (MissingEmailException) {
            return $failure("{$provider->label()} no compartió tu correo electrónico, que necesitamos para crear tu cuenta. Autoriza el permiso de correo o regístrate con tu correo y contraseña.");
        } catch (\Throwable $e) {
            log_message('error', "OAuth {$key}: " . $e->getMessage());

            return $failure("No pudimos validar tu cuenta de {$provider->label()}.");
        }

        $result = (new SocialAuthService())->loginOrRegister($key, $profile);
        if (! $result['ok']) {
            return $failure($result['error']);
        }

        if (! service('auth')->loginUser($result['user'], false, $key)) {
            session()->set('mfa_back', $back);

            return redirect()->to(site_url('ingresar/verificacion'));
        }

        $redirect = redirect()->to($this->safeReturnUrl($back, site_url('cuenta')));

        return ($result['created'] ?? false) ? $redirect->with('success', "¡Bienvenido a YoBusco! Tu cuenta se creó con {$provider->label()}.") : $redirect;
    }

    private function provider(string $key): SocialProviderInterface
    {
        $oauth = config(OAuth::class);

        return match ($key) {
            'google'   => new GoogleOAuthProvider($oauth),
            'facebook' => new FacebookOAuthProvider($oauth),
            default    => throw PageNotFoundException::forPageNotFound(),
        };
    }
}
