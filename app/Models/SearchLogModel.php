<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `search_logs`.
 */
class SearchLogModel extends BaseModel
{
    protected $table         = 'search_logs';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'user_id',
        'session_hash',
        'query',
        'normalized',
        'filters',
        'intent',
        'results_count',
        'category_id',
        'commune_id',
        'converted_to_request',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'filters' => '?json-array',
        'intent' => '?json-array',
    ];
}
