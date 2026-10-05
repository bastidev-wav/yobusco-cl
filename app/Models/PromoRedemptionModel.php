<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `promo_redemptions`.
 */
class PromoRedemptionModel extends BaseModel
{
    protected $table         = 'promo_redemptions';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'promo_code_id',
        'user_id',
    ];
}
