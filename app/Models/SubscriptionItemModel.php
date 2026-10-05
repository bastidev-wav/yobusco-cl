<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `subscription_items`.
 */
class SubscriptionItemModel extends BaseModel
{
    protected $table         = 'subscription_items';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'subscription_id',
        'item_type',
        'description',
        'quantity',
        'unit_price',
        'total',
        'feature_key',
        'feature_value',
        'metadata',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'metadata' => '?json-array',
    ];
}
