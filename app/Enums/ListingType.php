<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Tipos de publicación. El valor se almacena tal cual en `listings.type`.
 */
enum ListingType: string
{
    case PRODUCT       = 'PRODUCT';
    case SERVICE       = 'SERVICE';
    case REQUEST       = 'REQUEST';
    case JOB           = 'JOB';
    case PROPERTY_SALE = 'PROPERTY_SALE';
    case PROPERTY_RENT = 'PROPERTY_RENT';
    case BUSINESS      = 'BUSINESS';
    case OTHER         = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::PRODUCT       => 'Producto',
            self::SERVICE       => 'Servicio',
            self::REQUEST       => 'Solicitud',
            self::JOB           => 'Empleo',
            self::PROPERTY_SALE => 'Propiedad en venta',
            self::PROPERTY_RENT => 'Propiedad en arriendo',
            self::BUSINESS      => 'Negocio',
            self::OTHER         => 'Otro',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::PRODUCT       => 'Vende, permuta o compra cosas que ya no usas o que necesitas.',
            self::SERVICE       => 'Ofrece tu oficio, profesión o servicio a quien lo necesita.',
            self::REQUEST       => 'Cuéntanos qué necesitas y recibe propuestas de quienes pueden ayudarte.',
            self::JOB           => 'Publica una oferta de trabajo o busca tu próximo empleo.',
            self::PROPERTY_SALE => 'Casas, departamentos, terrenos y locales en venta.',
            self::PROPERTY_RENT => 'Propiedades para arrendar: casas, departamentos, piezas y más.',
            self::BUSINESS      => 'Da a conocer tu negocio o empresa.',
            self::OTHER         => 'Cualquier otra oferta que no encaje en las anteriores.',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::PRODUCT       => 'fa-solid fa-box-open',
            self::SERVICE       => 'fa-solid fa-screwdriver-wrench',
            self::REQUEST       => 'fa-solid fa-magnifying-glass-location',
            self::JOB           => 'fa-solid fa-briefcase',
            self::PROPERTY_SALE => 'fa-solid fa-house-circle-check',
            self::PROPERTY_RENT => 'fa-solid fa-key',
            self::BUSINESS      => 'fa-solid fa-store',
            self::OTHER         => 'fa-solid fa-shapes',
        };
    }

    /** Flujo del asistente de publicación: general | property | service | request. */
    public function flow(): string
    {
        return match ($this) {
            self::PROPERTY_SALE, self::PROPERTY_RENT => 'property',
            self::SERVICE                            => 'service',
            self::REQUEST                            => 'request',
            default                                  => 'general',
        };
    }

    public function isProperty(): bool
    {
        return $this === self::PROPERTY_SALE || $this === self::PROPERTY_RENT;
    }

    public function isRequest(): bool
    {
        return $this === self::REQUEST;
    }

    /** Tipos que representan una oferta (todo salvo solicitudes). */
    public function isOffer(): bool
    {
        return ! $this->isRequest();
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }

    /** @return list<string> */
    public static function propertyValues(): array
    {
        return [self::PROPERTY_SALE->value, self::PROPERTY_RENT->value];
    }

    public static function tryFromInsensitive(?string $value): ?self
    {
        return $value === null ? null : self::tryFrom(strtoupper(trim($value)));
    }
}
