<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Resultado de la moderación automática de imágenes.
 * El orden de severidad permite combinar varios proveedores (gana el peor).
 */
enum ModerationVerdict: string
{
    case SAFE          = 'safe';
    case SUSPICIOUS    = 'suspicious';
    case MANUAL_REVIEW = 'manual_review';
    case BLOCKED       = 'blocked';

    public function severity(): int
    {
        return match ($this) {
            self::SAFE          => 0,
            self::SUSPICIOUS    => 1,
            self::MANUAL_REVIEW => 2,
            self::BLOCKED       => 3,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::SAFE          => 'Segura',
            self::SUSPICIOUS    => 'Sospechosa',
            self::MANUAL_REVIEW => 'Revisión manual',
            self::BLOCKED       => 'Bloqueada',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::SAFE          => 'success',
            self::SUSPICIOUS    => 'warning',
            self::MANUAL_REVIEW => 'info',
            self::BLOCKED       => 'danger',
        };
    }

    /**
     * Estados cuya imagen es visible públicamente: `safe` y `suspicious` (señal débil: se
     * muestra pero queda en la cola de revisión). `manual_review` y `blocked` se ocultan.
     *
     * @return list<string>
     */
    public static function visibleValues(): array
    {
        return [self::SAFE->value, self::SUSPICIOUS->value];
    }

    /** Fragmento SQL `'safe','suspicious'` para filtros de visibilidad pública. */
    public static function visibleSql(): string
    {
        return "'" . implode("','", self::visibleValues()) . "'";
    }

    public function isVisible(): bool
    {
        return in_array($this->value, self::visibleValues(), true);
    }

    public function worst(self $other): self
    {
        return $other->severity() > $this->severity() ? $other : $this;
    }
}
