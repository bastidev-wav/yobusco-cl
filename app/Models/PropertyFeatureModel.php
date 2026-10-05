<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `property_features`.
 */
class PropertyFeatureModel extends BaseModel
{
    protected $table         = 'property_features';
    protected $primaryKey    = 'listing_id';
    protected $useAutoIncrement = false;
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'listing_id',
        'feature_key',
    ];
}
