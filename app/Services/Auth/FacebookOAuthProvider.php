<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Config\OAuth;

/**
 * Facebook Login (OAuth 2.0 + Graph API).
 *
 * Flujo: dialog/oauth → code → oauth/access_token → /me?fields=id,first_name,last_name,email.
 * Permisos: `public_profile` y `email` (no requieren revisión de la app). Si la persona no tiene un
 * correo confirmado en Facebook o lo deniega, Graph no devuelve `email` y se pide registrarse con correo.
 *
 * Correo verificado: Graph API solo devuelve direcciones confirmadas por Facebook, por lo que se
 * considera verificado; igualmente SocialAuthService no vincula automáticamente a cuentas locales cuyo
 * correo no está verificado y tienen contraseña (evita "pre-hijacking").
 */
class FacebookOAuthProvider implements SocialProviderInterface
{
    public function __construct(private readonly OAuth $config)
    {
    }

    public function key(): string
    {
        return 'facebook';
    }

    public function label(): string
    {
        return 'Facebook';
    }

    public function isConfigured(): bool
    {
        return $this->config->facebookEnabled();
    }

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        return 'https://www.facebook.com/' . $this->config->facebookGraphVersion . '/dialog/oauth?' . http_build_query([
            'client_id' => $this->config->facebookAppId, 'redirect_uri' => $redirectUri, 'state' => $state,
            'scope' => 'public_profile,email', 'response_type' => 'code',
        ]);
    }

    public function fetchProfile(string $code, string $redirectUri): array
    {
        $graph  = 'https://graph.facebook.com/' . $this->config->facebookGraphVersion;
        $client = service('curlrequest', ['timeout' => 10, 'http_errors' => false]);

        $token     = $client->get($graph . '/oauth/access_token', ['query' => [
            'client_id' => $this->config->facebookAppId, 'client_secret' => $this->config->facebookAppSecret, 'redirect_uri' => $redirectUri, 'code' => $code,
        ]]);
        $tokenData = json_decode((string) $token->getBody(), true);

        if ($token->getStatusCode() !== 200 || empty($tokenData['access_token'])) {
            throw new \RuntimeException('Facebook rechazó el intercambio de código.');
        }

        // `appsecret_proof` evita que un token filtrado se use fuera de este servidor.
        $proof = hash_hmac('sha256', (string) $tokenData['access_token'], $this->config->facebookAppSecret);
        $info  = $client->get($graph . '/me', ['query' => [
            'fields' => 'id,first_name,last_name,name,email', 'access_token' => $tokenData['access_token'], 'appsecret_proof' => $proof,
        ]]);
        $data = json_decode((string) $info->getBody(), true);

        if ($info->getStatusCode() !== 200 || empty($data['id'])) {
            throw new \RuntimeException('No se pudo obtener el perfil de Facebook.');
        }

        if (empty($data['email']) || ! filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            throw new MissingEmailException('Facebook no nos entregó tu correo electrónico.');
        }

        $name = trim((string) ($data['name'] ?? ''));

        return [
            'id' => (string) $data['id'], 'email' => mb_strtolower((string) $data['email']), 'email_verified' => true,
            'first_name' => (string) ($data['first_name'] ?? ($name !== '' ? explode(' ', $name)[0] : 'Usuario')),
            'last_name' => (string) ($data['last_name'] ?? ''),
        ];
    }
}
