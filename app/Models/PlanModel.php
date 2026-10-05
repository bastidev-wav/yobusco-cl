<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `plans`.
 */
class PlanModel extends BaseModel
{
    protected $table         = 'plans';
    protected $returnType    = \App\Entities\Plan::class;
    protected $useTimestamps = true;

    protected $allowedFields = [
        'code',
        'name',
        'tagline',
        'description',
        'price_monthly',
        'price_yearly',
        'currency',
        'is_custom_price',
        'is_popular',
        'is_public',
        'is_active',
        'audience',
        'position',
    ];
}
