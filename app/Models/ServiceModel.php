<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `services`.
 */
class ServiceModel extends BaseModel
{
    protected $table         = 'services';
    protected $primaryKey    = 'listing_id';
    protected $useAutoIncrement = false;
    protected $useTimestamps = false;

    protected $allowedFields = [
        'listing_id',
        'modality',
        'price_unit',
        'availability_text',
        'availability',
        'coverage_type',
        'coverage_radius_km',
        'coverage_communes',
        'experience_years',
        'certifications',
        'includes',
        'response_time',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'availability' => '?json-array',
        'coverage_communes' => '?json-array',
        'certifications' => '?json-array',
    ];
}
