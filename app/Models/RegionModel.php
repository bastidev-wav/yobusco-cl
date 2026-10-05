<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `regions`.
 */
class RegionModel extends BaseModel
{
    protected $table         = 'regions';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'code',
        'name',
        'slug',
        'position',
    ];
}
