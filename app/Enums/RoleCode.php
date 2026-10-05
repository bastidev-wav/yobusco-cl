<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Códigos de rol del sistema (tabla `roles`).
 */
enum RoleCode: string
{
    case USER         = 'USER';
    case PROFESSIONAL = 'PROFESSIONAL';
    case BUSINESS     = 'BUSINESS';
    case REAL_ESTATE  = 'REAL_ESTATE';
    case MODERATOR    = 'MODERATOR';
    case ADMIN        = 'ADMIN';
    case SUPER_ADMIN  = 'SUPER_ADMIN';

    public function label(): string
    {
        return match ($this) {
            self::USER         => 'Usuario',
            self::PROFESSIONAL => 'Profesional',
            self::BUSINESS     => 'Empresa',
            self::REAL_ESTATE  => 'Inmobiliaria',
            self::MODERATOR    => 'Moderador',
            self::ADMIN        => 'Administrador',
            self::SUPER_ADMIN  => 'Super administrador',
        };
    }

    /** Nivel jerárquico: se usa para impedir escalamiento de privilegios. */
    public function level(): int
    {
        return match ($this) {
            self::USER         => 10,
            self::PROFESSIONAL => 20,
            self::BUSINESS, self::REAL_ESTATE => 30,
            self::MODERATOR    => 60,
            self::ADMIN        => 80,
            self::SUPER_ADMIN  => 100,
        };
    }

    public function isStaff(): bool
    {
        return $this->level() >= 60;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
