<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `professional_profiles`.
 */
class ProfessionalProfileModel extends BaseModel
{
    protected $table         = 'professional_profiles';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'user_id',
        'slug',
        'headline',
        'about',
        'experience_years',
        'certifications',
        'languages',
        'specialties',
        'coverage_type',
        'coverage_radius_km',
        'coverage_communes',
        'rate_from',
        'website',
        'social',
        'is_public',
        'impressions',
        'leads_count',
        'quotes_sent',
        'quotes_accepted',
        'conversions',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'certifications' => '?json-array',
        'languages' => '?json-array',
        'specialties' => '?json-array',
        'coverage_communes' => '?json-array',
        'social' => '?json-array',
    ];
}
