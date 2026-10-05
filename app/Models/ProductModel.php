<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `products`.
 */
class ProductModel extends BaseModel
{
    protected $table         = 'products';
    protected $primaryKey    = 'listing_id';
    protected $useAutoIncrement = false;
    protected $useTimestamps = false;

    protected $allowedFields = [
        'listing_id',
        'deal_type',
        'brand',
        'model',
        'item_condition',
        'quantity',
        'trade_wanted',
        'shipping',
        'warranty_text',
    ];
}
