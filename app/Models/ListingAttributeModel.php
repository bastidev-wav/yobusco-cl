<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `listing_attributes`.
 */
class ListingAttributeModel extends BaseModel
{
    protected $table         = 'listing_attributes';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'listing_id',
        'attr_key',
        'attr_value',
        'value_num',
    ];
}
