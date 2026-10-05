<?php

declare(strict_types=1);

namespace App\Entities;

use CodeIgniter\Entity\Entity;

/**
 * Entidad base: fechas como Time y helpers de lectura segura.
 */
abstract class BaseEntity extends Entity
{
    protected $dates = ['created_at', 'updated_at', 'deleted_at'];

    /** Lee un atributo crudo (sin cast) o un valor por defecto. */
    public function raw(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }
}
