<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `favorites`.
 */
class FavoriteModel extends BaseModel
{
    protected $table         = 'favorites';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'user_id',
        'listing_id',
    ];
}
