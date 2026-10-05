<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `plan_features`.
 */
class PlanFeatureModel extends BaseModel
{
    protected $table         = 'plan_features';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'plan_id',
        'feature_key',
        'feature_value',
    ];
}
