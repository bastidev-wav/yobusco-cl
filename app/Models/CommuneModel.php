<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `communes`.
 */
class CommuneModel extends BaseModel
{
    protected $table         = 'communes';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'region_id',
        'name',
        'slug',
        'province',
        'city',
        'lat',
        'lng',
        'is_major',
    ];
}
