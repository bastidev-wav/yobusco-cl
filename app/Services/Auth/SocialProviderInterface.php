<?php

declare(strict_types=1);

namespace App\Services\Auth;

/**
 * Proveedor de identidad externo (flujo de código de autorización OAuth2).
 */
interface SocialProviderInterface
{
    /** Clave estable guardada en `social_accounts.provider` y usada en las rutas (/auth/{clave}). */
    public function key(): string;

    public function label(): string;

    /** ¿Hay credenciales en `.env`? */
    public function isConfigured(): bool;

    public function authorizationUrl(string $state, string $redirectUri): string;

    /**
     * Intercambia el código por el perfil del usuario.
     *
     * `email_verified` debe ser true SOLO si el proveedor garantiza que el correo fue confirmado: de ello
     * depende que se pueda vincular a una cuenta existente por correo.
     *
     * @return array{id: string, email: string, email_verified: bool, first_name: string, last_name: string}
     *
     * @throws \RuntimeException si el proveedor rechaza el código o no entrega los datos mínimos
     */
    public function fetchProfile(string $code, string $redirectUri): array;
}
