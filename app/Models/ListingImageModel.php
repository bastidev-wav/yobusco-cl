<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `listing_images`.
 */
class ListingImageModel extends BaseModel
{
    protected $table         = 'listing_images';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'listing_id',
        'media_asset_id',
        'position',
        'is_primary',
        'role',
        'caption',
    ];
}
