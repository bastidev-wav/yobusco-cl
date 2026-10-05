<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `listing_promotions`.
 */
class ListingPromotionModel extends BaseModel
{
    protected $table         = 'listing_promotions';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'listing_id',
        'user_id',
        'kind',
        'starts_at',
        'ends_at',
        'credits_spent',
        'status',
    ];
}
