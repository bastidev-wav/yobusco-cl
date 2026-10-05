<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `credit_packages`.
 */
class CreditPackageModel extends BaseModel
{
    protected $table         = 'credit_packages';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'name',
        'credits',
        'bonus_credits',
        'price_clp',
        'is_active',
        'promo_label',
        'position',
    ];
}
