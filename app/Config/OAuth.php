<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Login social. Un proveedor solo se muestra en la interfaz si tiene credenciales.
 * Las credenciales van EXCLUSIVAMENTE en `.env` (oauth.googleClientId, etc.).
 *
 * Google:   OAuth2/OIDC  (App\Services\Auth\GoogleOAuthProvider).
 * Facebook: Facebook Login / Graph API  (App\Services\Auth\FacebookOAuthProvider).
 *
 * URIs de redirección que debes registrar en cada proveedor (reemplaza el dominio):
 *   Google:   {baseURL}auth/google/callback
 *   Facebook: {baseURL}auth/facebook/callback
 */
class OAuth extends BaseConfig
{
    public string $googleClientId = '';
    public string $googleClientSecret = '';

    public string $facebookAppId = '';
    public string $facebookAppSecret = '';

    /** Versión de la Graph API de Facebook. */
    public string $facebookGraphVersion = 'v21.0';

    public function googleEnabled(): bool
    {
        return $this->googleClientId !== '' && $this->googleClientSecret !== '';
    }

    public function facebookEnabled(): bool
    {
        return $this->facebookAppId !== '' && $this->facebookAppSecret !== '';
    }
}
