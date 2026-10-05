<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `categories`.
 */
class CategoryModel extends BaseModel
{
    protected $table         = 'categories';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'slug',
        'name',
        'description',
        'icon',
        'listing_types',
        'position',
        'is_active',
        'show_in_home',
        'seo_title',
        'seo_description',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'listing_types' => '?json-array',
    ];
}
