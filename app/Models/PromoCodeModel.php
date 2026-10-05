<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `promo_codes`.
 */
class PromoCodeModel extends BaseModel
{
    protected $table         = 'promo_codes';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'code',
        'description',
        'credits',
        'max_uses',
        'used_count',
        'starts_at',
        'ends_at',
        'is_active',
    ];
}
