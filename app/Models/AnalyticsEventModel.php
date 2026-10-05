<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `analytics_events`.
 */
class AnalyticsEventModel extends BaseModel
{
    protected $table         = 'analytics_events';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'event',
        'user_id',
        'session_hash',
        'listing_id',
        'category_id',
        'commune_id',
        'value',
        'meta',
        'ip_hash',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'meta' => '?json-array',
    ];
}
