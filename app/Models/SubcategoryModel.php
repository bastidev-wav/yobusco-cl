<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `subcategories`.
 */
class SubcategoryModel extends BaseModel
{
    protected $table         = 'subcategories';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'category_id',
        'parent_id',
        'slug',
        'name',
        'description',
        'icon',
        'listing_types',
        'position',
        'is_active',
        'seo_title',
        'seo_description',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'listing_types' => '?json-array',
    ];
}
