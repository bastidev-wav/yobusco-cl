<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `portfolio_items`.
 */
class PortfolioItemModel extends BaseModel
{
    protected $table         = 'portfolio_items';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'professional_id',
        'business_id',
        'title',
        'description',
        'media_asset_id',
        'url',
        'position',
    ];
}
