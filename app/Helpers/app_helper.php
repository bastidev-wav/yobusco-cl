<?php

declare(strict_types=1);

use App\Services\SettingsService;
use Config\Platform;

if (! function_exists('setting')) {
    /**
     * Lee una configuración editable (tabla `settings`) con respaldo a su valor por defecto.
     */
    function setting(string $key, mixed $default = null): mixed
    {
        /** @var SettingsService $settings */
        $settings = service('settings');

        return $settings->get($key, $default);
    }
}

if (! function_exists('platform')) {
    /** Configuración estática de la plataforma (Config\Platform). */
    function platform(): Platform
    {
        return config(Platform::class);
    }
}

if (! function_exists('client_ip')) {
    /** IP del cliente (segura en CLI). */
    function client_ip(): string
    {
        try {
            $request = service('request');

            return $request->getIPAddress() ?: '0.0.0.0';
        } catch (Throwable) {
            return '0.0.0.0';
        }
    }
}

if (! function_exists('client_user_agent')) {
    function client_user_agent(): string
    {
        try {
            $ua = service('request')->getServer('HTTP_USER_AGENT');

            return mb_substr((string) ($ua ?? ''), 0, 250);
        } catch (Throwable) {
            return '';
        }
    }
}

if (! function_exists('now_db')) {
    /** Fecha/hora actual en formato de base de datos. */
    function now_db(int $offsetSeconds = 0): string
    {
        return date('Y-m-d H:i:s', time() + $offsetSeconds);
    }
}

if (! function_exists('json_flags')) {
    /** Flags JSON seguros para incrustar en atributos HTML. */
    function json_flags(): int
    {
        return JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    }
}

if (! function_exists('is_ajax_request')) {
    function is_ajax_request(): bool
    {
        $request = service('request');

        return $request->isAJAX() || str_contains((string) $request->getHeaderLine('Accept'), 'application/json');
    }
}
