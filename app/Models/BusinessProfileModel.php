<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `business_profiles`.
 */
class BusinessProfileModel extends BaseModel
{
    protected $table         = 'business_profiles';
    protected $useSoftDeletes = true;
    protected $useTimestamps = true;

    protected $allowedFields = [
        'owner_user_id',
        'slug',
        'trade_name',
        'legal_name',
        'rut_enc',
        'rut_hash',
        'logo_media_id',
        'description',
        'address_line',
        'show_address',
        'commune_id',
        'phone',
        'email',
        'website',
        'social',
        'is_real_estate',
        'status',
        'impressions',
        'leads_count',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'social' => '?json-array',
    ];
}
