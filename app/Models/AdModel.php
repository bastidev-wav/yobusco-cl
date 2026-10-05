<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `ads`.
 */
class AdModel extends BaseModel
{
    protected $table         = 'ads';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'title',
        'advertiser',
        'slot',
        'image_media_id',
        'target_url',
        'alt_text',
        'starts_at',
        'ends_at',
        'status',
        'impressions',
        'clicks',
        'created_by',
    ];
}
