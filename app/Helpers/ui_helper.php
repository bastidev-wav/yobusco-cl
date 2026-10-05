<?php

declare(strict_types=1);

use App\Entities\Listing;

if (! function_exists('icon')) {
    /**
     * Icono Font Awesome (Free, autoalojado). Acepta "fa-solid fa-tag" o solo "tag".
     */
    function icon(string $name, string $extra = ''): string
    {
        $classes = str_contains($name, 'fa-') ? $name : 'fa-solid fa-' . $name;

        return '<i class="' . esc(trim($classes . ' ' . $extra), 'attr') . '" aria-hidden="true"></i>';
    }
}

if (! function_exists('component')) {
    /**
     * Renderiza un componente reutilizable de app/Views/components/{name}.php
     *
     * @param array<string, mixed> $data
     */
    function component(string $name, array $data = []): string
    {
        // Renderizador NUEVO (no compartido): el compartido conserva las variables de la vista padre
        // (saveData) y se filtrarían a los componentes (p. ej. `$type` o `$name` de la página
        // pisarían los valores por defecto del componente).
        return \Config\Services::renderer(null, null, false)->setData($data)->render('components/' . $name, ['saveData' => false]);
    }
}

if (! function_exists('asset')) {
    /** URL de un recurso público con versión por fecha de modificación (cache busting). */
    function asset(string $path): string
    {
        $file    = FCPATH . 'assets/' . ltrim($path, '/');
        $version = is_file($file) ? filemtime($file) : 1;

        return base_url('assets/' . ltrim($path, '/')) . '?v=' . $version;
    }
}

if (! function_exists('media_url')) {
    /**
     * URL de una imagen servida por MediaController (control de acceso + caché).
     * Si no hay imagen devuelve un placeholder vectorial.
     */
    function media_url(?string $uuid, string $variant = 'medium', string $placeholder = 'listing'): string
    {
        if (empty($uuid)) {
            return asset('img/placeholder-' . $placeholder . '.svg');
        }

        return site_url('media/' . $uuid . '/' . $variant);
    }
}

if (! function_exists('json_attr')) {
    /** JSON seguro para atributos HTML (x-data, data-*). */
    function json_attr(mixed $data): string
    {
        return esc((string) json_encode($data, json_flags()), 'attr');
    }
}

if (! function_exists('nav_active')) {
    /** Devuelve $class si la ruta actual coincide con alguno de los patrones (uri_string). */
    function nav_active(string|array $patterns, string $class = 'is-active'): string
    {
        $current = trim(uri_string(), '/');
        foreach ((array) $patterns as $pattern) {
            $pattern = trim($pattern, '/');
            if ($pattern === '' ? $current === '' : ($current === $pattern || str_starts_with($current, $pattern . '/'))) {
                return $class;
            }
        }

        return '';
    }
}

if (! function_exists('map_tiles_meta')) {
    /** Metaetiqueta con el servidor de teselas del mapa (la lee public/assets/js/map.js). */
    function map_tiles_meta(): string
    {
        $c = platform();

        return '<meta name="yb-map-tiles" content="' . esc((string) json_encode([
            'url' => $c->mapTileUrl, 'attribution' => $c->mapTileAttribution, 'subdomains' => $c->mapTileSubdomains, 'maxZoom' => $c->mapTileMaxZoom,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'attr') . '">';
    }
}

if (! function_exists('yb_csrf_meta')) {
    /** Metas con el token CSRF para peticiones AJAX (header X-CSRF-TOKEN). */
    function yb_csrf_meta(): string
    {
        return '<meta name="csrf-token" content="' . esc(csrf_hash(), 'attr') . '">' . "\n"
            . '<meta name="csrf-header" content="' . esc(config('Security')->headerName, 'attr') . '">';
    }
}

if (! function_exists('checked')) {
    function checked(mixed $value, mixed $current): string
    {
        return (string) $value === (string) $current ? 'checked' : '';
    }
}

if (! function_exists('selected')) {
    function selected(mixed $value, mixed $current): string
    {
        return (string) $value === (string) $current ? 'selected' : '';
    }
}

if (! function_exists('field_error')) {
    /**
     * Mensaje de error de un campo (de $errors del controlador o de validation_errors()).
     *
     * @param array<string, string>|null $errors
     */
    function field_error(string $field, ?array $errors = null): string
    {
        $errors ??= session('errors') ?? [];

        return (string) ($errors[$field] ?? '');
    }
}

if (! function_exists('listing_section_url')) {
    /** URL de la sección pública de un tipo de publicación. */
    function listing_section_url(string $type): string
    {
        return match ($type) {
            'PRODUCT'       => site_url('productos'),
            'SERVICE'       => site_url('servicios'),
            'REQUEST'       => site_url('solicitudes'),
            'JOB'           => site_url('trabajos'),
            'PROPERTY_SALE' => site_url('propiedades/venta'),
            'PROPERTY_RENT' => site_url('propiedades/arriendo'),
            'BUSINESS'      => site_url('negocios'),
            default         => site_url('buscar'),
        };
    }
}

if (! function_exists('seller_name')) {
    /** Nombre público del vendedor en una tarjeta de publicación (respeta su privacidad). */
    function seller_name(Listing $listing): string
    {
        return \App\Libraries\Identity::displayName(
            (string) $listing->raw('seller_first_name', ''), (string) $listing->raw('seller_last_name', ''),
            (string) ($listing->raw('seller_name_mode') ?: 'full'), $listing->raw('seller_alias'),
        );
    }
}

if (! function_exists('preload_favorites')) {
    /**
     * Carga de una vez los favoritos del usuario para un conjunto de publicaciones
     * (evita una consulta por tarjeta). Se consulta con listing_is_favorite().
     *
     * @param list<Listing> $listings
     */
    function preload_favorites(array $listings): void
    {
        $GLOBALS['__yb_favorites'] = [];
        $user = service('auth')->user();
        if ($user === null || $listings === []) {
            return;
        }

        $ids = array_map(static fn (Listing $l): int => $l->id, $listings);
        foreach (service('listings')->favoritedIds($user->id, $ids) as $id) {
            $GLOBALS['__yb_favorites'][$id] = true;
        }
    }
}

if (! function_exists('listing_is_favorite')) {
    function listing_is_favorite(int $listingId): bool
    {
        return isset($GLOBALS['__yb_favorites'][$listingId]);
    }
}

if (! function_exists('brand_css')) {
    /**
     * Si el administrador cambió el color principal, genera la variante de tokens (hover, texto
     * accesible, fondo suave y color sobre-marca) para claro y oscuro. Con #FF8800 no emite nada.
     */
    function brand_css(): string
    {
        $hex = strtolower((string) setting('site.primary_color', '#FF8800'));
        if (! preg_match('/^#[0-9a-f]{6}$/', $hex) || $hex === '#ff8800') {
            return '';
        }

        $rgb = [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
        $lum = static function (array $c): float {
            $f = static fn (int $v): float => ($v /= 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;

            return 0.2126 * $f($c[0]) + 0.7152 * $f($c[1]) + 0.0722 * $f($c[2]);
        };
        $mix = static fn (array $a, array $b, float $t): array => array_map(static fn ($x, $y): int => (int) round($x * (1 - $t) + $y * $t), $a, $b);
        $toHex = static fn (array $c): string => sprintf('#%02x%02x%02x', ...$c);

        // Texto de color de marca sobre blanco: se oscurece hasta lograr contraste >= 4.5.
        $ink = $rgb;
        for ($i = 0; $i < 20 && (1.05 / ($lum($ink) + 0.05)) < 4.5; $i++) {
            $ink = $mix($ink, [0, 0, 0], 0.1);
        }

        $onBrand = $lum($rgb) > 0.35 ? '#1a0f00' : '#ffffff';

        $light = sprintf('--brand:%s;--brand-hover:%s;--brand-ink:%s;--brand-soft:%s;--on-brand:%s;', $hex, $toHex($mix($rgb, [0, 0, 0], 0.12)), $toHex($ink), $toHex($mix($rgb, [255, 255, 255], 0.88)), $onBrand);
        $dark  = sprintf('--brand:%s;--brand-hover:%s;--brand-ink:%s;--brand-soft:%s;--on-brand:%s;', $hex, $toHex($mix($rgb, [255, 255, 255], 0.12)), $toHex($mix($rgb, [255, 255, 255], 0.15)), $toHex($mix($rgb, [13, 13, 13], 0.82)), $onBrand);

        return '<style {csp-style-nonce}>:root{' . $light . '}:root.dark{' . $dark . '}</style>';
    }
}

if (! function_exists('flash_messages')) {
    /** @return list<array{type: string, message: string}> mensajes flash para los toasts */
    function flash_messages(): array
    {
        $out = [];
        foreach (['success', 'error', 'warning', 'info'] as $type) {
            $msg = session()->getFlashdata($type);
            foreach ((array) $msg as $m) {
                if (is_string($m) && $m !== '') {
                    $out[] = ['type' => $type, 'message' => $m];
                }
            }
        }

        return $out;
    }
}

if (! function_exists('brand_head')) {
    /** Íconos de la marca para <head> (favicon, Apple touch icon) a partir de los PNG generados. */
    function brand_head(): string
    {
        return '<link rel="icon" type="image/png" sizes="32x32" href="' . asset('img/brand/favicon-32.png') . '">' . "\n    "
            . '<link rel="icon" type="image/png" sizes="16x16" href="' . asset('img/brand/favicon-16.png') . '">' . "\n    "
            . '<link rel="shortcut icon" href="' . base_url('favicon.ico') . '">' . "\n    "
            . '<link rel="apple-touch-icon" sizes="180x180" href="' . asset('img/brand/apple-touch-icon.png') . '">';
    }
}
