<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Estados del ciclo de vida de una publicación.
 */
enum ListingStatus: string
{
    case DRAFT     = 'draft';
    case PENDING   = 'pending';
    case PUBLISHED = 'published';
    case PAUSED    = 'paused';
    case SOLD      = 'sold';
    case RENTED    = 'rented';
    case EXPIRED   = 'expired';
    case REJECTED  = 'rejected';
    case DELETED   = 'deleted';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT     => 'Borrador',
            self::PENDING   => 'En revisión',
            self::PUBLISHED => 'Publicada',
            self::PAUSED    => 'Pausada',
            self::SOLD      => 'Vendida',
            self::RENTED    => 'Arrendada',
            self::EXPIRED   => 'Vencida',
            self::REJECTED  => 'Rechazada',
            self::DELETED   => 'Eliminada',
        };
    }

    /** Variante visual del badge (success|warning|danger|neutral|info). */
    public function tone(): string
    {
        return match ($this) {
            self::PUBLISHED          => 'success',
            self::PENDING            => 'warning',
            self::REJECTED, self::DELETED => 'danger',
            self::SOLD, self::RENTED => 'info',
            default                  => 'neutral',
        };
    }

    /** Estados que consumen cupo del plan. */
    public static function activeValues(): array
    {
        return [self::PENDING->value, self::PUBLISHED->value, self::PAUSED->value];
    }

    /** Estados visibles públicamente. */
    public static function publicValues(): array
    {
        return [self::PUBLISHED->value];
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
