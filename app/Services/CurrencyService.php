<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Conversión a CLP para ordenar y filtrar precios de publicaciones en UF o USD.
 * Los valores vigentes se editan en Administración > Configuración (finance.*).
 */
class CurrencyService
{
    public function ufValue(): float
    {
        return max((float) service('settings')->get('finance.uf_value', platform()->ufValue), 1.0);
    }

    public function usdValue(): float
    {
        return max((float) service('settings')->get('finance.usd_value', platform()->usdValue), 1.0);
    }

    public function toClp(?float $amount, string $currency): ?int
    {
        if ($amount === null) {
            return null;
        }

        return (int) round(match ($currency) {
            'UF'    => $amount * $this->ufValue(),
            'USD'   => $amount * $this->usdValue(),
            default => $amount,
        });
    }

    /** CLP a la moneda indicada (para mostrar equivalencias). */
    public function fromClp(float $clp, string $currency): float
    {
        return match ($currency) {
            'UF'    => $clp / $this->ufValue(),
            'USD'   => $clp / $this->usdValue(),
            default => $clp,
        };
    }
}
