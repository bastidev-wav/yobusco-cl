<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `properties`.
 */
class PropertyModel extends BaseModel
{
    protected $table         = 'properties';
    protected $primaryKey    = 'listing_id';
    protected $useAutoIncrement = false;
    protected $useTimestamps = false;

    protected $allowedFields = [
        'listing_id',
        'operation',
        'land_area',
        'built_area',
        'bedrooms',
        'bathrooms',
        'parking_spots',
        'storage_units',
        'has_terrace',
        'terrace_area',
        'has_garden',
        'has_pool',
        'orientation',
        'year_built',
        'floor_number',
        'total_floors',
        'common_expenses',
        'property_tax',
        'furnished',
        'pets_allowed',
        'available_from',
        'condition_state',
        'deposit_months',
        'min_contract_months',
        'topography',
        'road_access',
        'has_water',
        'has_electricity',
        'has_sewage',
        'utilities_feasibility',
        'rol_sii',
    ];
}
