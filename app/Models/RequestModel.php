<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `requests`.
 */
class RequestModel extends BaseModel
{
    protected $table         = 'requests';
    protected $primaryKey    = 'listing_id';
    protected $useAutoIncrement = false;
    protected $useTimestamps = false;

    protected $allowedFields = [
        'listing_id',
        'target_kind',
        'property_operation',
        'budget_min',
        'budget_max',
        'budget_currency',
        'needed_by',
        'date_flexible',
        'urgency',
        'requirements',
        'request_state',
        'accepted_quote_id',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'requirements' => '?json-array',
    ];
}
