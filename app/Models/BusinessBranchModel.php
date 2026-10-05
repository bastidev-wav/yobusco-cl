<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `business_branches`.
 */
class BusinessBranchModel extends BaseModel
{
    protected $table         = 'business_branches';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'business_id',
        'name',
        'address_line',
        'commune_id',
        'phone',
        'lat',
        'lng',
        'is_main',
    ];
}
