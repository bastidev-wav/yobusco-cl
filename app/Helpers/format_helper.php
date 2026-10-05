<?php

declare(strict_types=1);

use App\Entities\Listing;
use CodeIgniter\I18n\Time;

if (! function_exists('money')) {
    /**
     * Formato chileno de montos: $499.990 · UF 3.500,5 · US$ 1.200
     */
    function money(float|int|string|null $amount, string $currency = 'CLP'): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }

        $amount = (float) $amount;

        return match ($currency) {
            'UF'    => 'UF ' . rtrim(rtrim(number_format($amount, 2, ',', '.'), '0'), ','),
            'USD'   => 'US$ ' . number_format($amount, 0, ',', '.'),
            default => '$' . number_format($amount, 0, ',', '.'),
        };
    }
}

if (! function_exists('price_label')) {
    /**
     * Etiqueta de precio según el modo (fijo, desde, a convenir, consultar, gratis) o el
     * presupuesto en solicitudes.
     *
     * @param Listing|array<string, mixed> $listing
     */
    function price_label(Listing|array $listing): string
    {
        $get = static fn (string $k): mixed => $listing instanceof Listing ? $listing->raw($k) : ($listing[$k] ?? null);

        if ($get('type') === 'REQUEST') {
            $min = $get('budget_min');
            $max = $get('budget_max');
            $cur = (string) ($get('budget_currency') ?: 'CLP');
            if ($min !== null && $max !== null) {
                return money($min, $cur) . ' – ' . money($max, $cur);
            }
            if ($max !== null) {
                return 'Hasta ' . money($max, $cur);
            }
            if ($min !== null) {
                return 'Desde ' . money($min, $cur);
            }

            return 'Presupuesto abierto';
        }

        $mode  = (string) ($get('price_mode') ?: 'fixed');
        $price = $get('price');
        $cur   = (string) ($get('currency') ?: 'CLP');
        $rent  = $get('type') === 'PROPERTY_RENT' ? '/mes' : '';

        return match (true) {
            $mode === 'free'                              => 'Gratis',
            $mode === 'on_request'                        => 'Consultar precio',
            $price === null || (float) $price <= 0        => 'A convenir',
            $mode === 'from'                              => 'Desde ' . money($price, $cur) . $rent,
            $mode === 'negotiable'                        => money($price, $cur) . $rent . ' · negociable',
            default                                       => money($price, $cur) . $rent,
        };
    }
}

if (! function_exists('date_es')) {
    /**
     * Fecha en español: "4 oct 2026" o "4 oct 2026, 15:30".
     */
    function date_es(Time|string|int|null $date, bool $withTime = false): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        $ts = $date instanceof Time ? $date->getTimestamp() : (is_int($date) ? $date : strtotime($date));
        if ($ts === false) {
            return '';
        }

        $months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        $out    = date('j', $ts) . ' ' . $months[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);

        return $withTime ? $out . ', ' . date('H:i', $ts) : $out;
    }
}

if (! function_exists('time_ago')) {
    /** "hace 3 horas", "hace 2 días". */
    function time_ago(Time|string|int|null $date): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        $ts = $date instanceof Time ? $date->getTimestamp() : (is_int($date) ? $date : strtotime($date));
        if ($ts === false) {
            return '';
        }

        $diff = max(time() - $ts, 0);

        return match (true) {
            $diff < 60      => 'hace un momento',
            $diff < 3600    => 'hace ' . ($m = (int) floor($diff / 60)) . ($m === 1 ? ' minuto' : ' minutos'),
            $diff < 86400   => 'hace ' . ($h = (int) floor($diff / 3600)) . ($h === 1 ? ' hora' : ' horas'),
            $diff < 2592000 => 'hace ' . ($d = (int) floor($diff / 86400)) . ($d === 1 ? ' día' : ' días'),
            $diff < 31536000 => 'hace ' . ($mo = (int) floor($diff / 2592000)) . ($mo === 1 ? ' mes' : ' meses'),
            default         => date_es($ts),
        };
    }
}

if (! function_exists('area_label')) {
    function area_label(float|int|string|null $m2, string $suffix = 'm²'): string
    {
        if ($m2 === null || $m2 === '' || (float) $m2 <= 0) {
            return '';
        }

        return rtrim(rtrim(number_format((float) $m2, 1, ',', '.'), '0'), ',') . ' ' . $suffix;
    }
}

if (! function_exists('number_es')) {
    function number_es(float|int|string|null $n, int $decimals = 0): string
    {
        return number_format((float) $n, $decimals, ',', '.');
    }
}

if (! function_exists('plural_es')) {
    function plural_es(int $n, string $one, string $many): string
    {
        return $n . ' ' . ($n === 1 ? $one : $many);
    }
}

if (! function_exists('bytes_label')) {
    function bytes_label(int $bytes): string
    {
        return match (true) {
            $bytes >= 1048576 => number_format($bytes / 1048576, 1, ',', '.') . ' MB',
            $bytes >= 1024    => number_format($bytes / 1024, 0, ',', '.') . ' KB',
            default           => $bytes . ' B',
        };
    }
}

if (! function_exists('rating_label')) {
    function rating_label(float|int|string|null $rating): string
    {
        return number_format((float) $rating, 1, ',', '.');
    }
}
