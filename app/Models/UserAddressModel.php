<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `user_addresses`.
 */
class UserAddressModel extends BaseModel
{
    protected $table         = 'user_addresses';
    protected $useSoftDeletes = true;
    protected $useTimestamps = true;

    protected $allowedFields = [
        'user_id',
        'label',
        'street',
        'number',
        'apartment',
        'commune_id',
        'city',
        'region_id',
        'postal_code',
        'lat',
        'lng',
        'is_default',
        'is_billing',
    ];
}
