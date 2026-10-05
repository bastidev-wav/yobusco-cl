<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `quotes`.
 */
class QuoteModel extends BaseModel
{
    protected $table         = 'quotes';
    protected $returnType    = \App\Entities\Quote::class;
    protected $useTimestamps = true;

    protected $allowedFields = [
        'request_id',
        'professional_id',
        'service_listing_id',
        'price',
        'currency',
        'description',
        'estimated_date',
        'duration_text',
        'conditions',
        'included_services',
        'valid_until',
        'status',
        'is_saved',
        'match_score',
        'viewed_at',
        'responded_at',
        'reject_reason',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'included_services' => '?json-array',
    ];
}
