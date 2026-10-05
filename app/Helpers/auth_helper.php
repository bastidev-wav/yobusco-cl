<?php

declare(strict_types=1);

use App\Entities\User;
use App\Services\AuthService;
use App\Services\SeoService;

if (! function_exists('auth')) {
    function auth(): AuthService
    {
        return service('auth');
    }
}

if (! function_exists('current_user')) {
    function current_user(): ?User
    {
        return service('auth')->user();
    }
}

if (! function_exists('is_logged_in')) {
    function is_logged_in(): bool
    {
        return service('auth')->check();
    }
}

if (! function_exists('can')) {
    /** ¿El usuario actual tiene el permiso? (Solo para presentación: la autorización real está en filtros/servicios). */
    function can(string $permission): bool
    {
        return service('auth')->can($permission);
    }
}

if (! function_exists('has_role')) {
    function has_role(string ...$roles): bool
    {
        return service('auth')->hasRole(...$roles);
    }
}

if (! function_exists('seo')) {
    function seo(): SeoService
    {
        return service('seo');
    }
}
