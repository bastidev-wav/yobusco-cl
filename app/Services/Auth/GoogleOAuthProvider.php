<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Config\OAuth;

/**
 * Cliente OAuth2/OpenID Connect de Google (flujo de código de autorización).
 * Endpoints oficiales: accounts.google.com (autorización), oauth2.googleapis.com (token) y
 * openidconnect.googleapis.com (userinfo). Requiere `oauth.googleClientId/Secret` en `.env`.
 */
class GoogleOAuthProvider implements SocialProviderInterface
{
    private const AUTH_URL  = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const INFO_URL  = 'https://openidconnect.googleapis.com/v1/userinfo';

    public function __construct(private readonly OAuth $config)
    {
    }

    public function key(): string
    {
        return 'google';
    }

    public function label(): string
    {
        return 'Google';
    }

    public function isConfigured(): bool
    {
        return $this->config->googleEnabled();
    }

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => $this->config->googleClientId, 'redirect_uri' => $redirectUri, 'response_type' => 'code',
            'scope' => 'openid email profile', 'state' => $state, 'access_type' => 'online', 'prompt' => 'select_account',
        ]);
    }

    /**
     * Intercambia el código y devuelve el perfil verificado.
     *
     * @return array{id: string, email: string, email_verified: bool, first_name: string, last_name: string}
     */
    public function fetchProfile(string $code, string $redirectUri): array
    {
        $client = service('curlrequest', ['timeout' => 10, 'http_errors' => false]);

        $token = $client->post(self::TOKEN_URL, ['form_params' => [
            'code' => $code, 'client_id' => $this->config->googleClientId, 'client_secret' => $this->config->googleClientSecret,
            'redirect_uri' => $redirectUri, 'grant_type' => 'authorization_code',
        ]]);

        $tokenData = json_decode((string) $token->getBody(), true);
        if ($token->getStatusCode() !== 200 || empty($tokenData['access_token'])) {
            throw new \RuntimeException('Google rechazó el intercambio de código.');
        }

        $info = $client->get(self::INFO_URL, ['headers' => ['Authorization' => 'Bearer ' . $tokenData['access_token']]]);
        $data = json_decode((string) $info->getBody(), true);
        if ($info->getStatusCode() !== 200 || empty($data['sub']) || empty($data['email'])) {
            throw new \RuntimeException('No se pudo obtener el perfil de Google.');
        }

        return [
            'id' => (string) $data['sub'], 'email' => mb_strtolower((string) $data['email']), 'email_verified' => ! empty($data['email_verified']),
            'first_name' => (string) ($data['given_name'] ?? explode(' ', (string) ($data['name'] ?? 'Usuario'))[0]),
            'last_name' => (string) ($data['family_name'] ?? ''),
        ];
    }
}
