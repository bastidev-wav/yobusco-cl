<?php

declare(strict_types=1);

namespace App\Entities;

class Plan extends BaseEntity
{
    protected $casts = [
        'id'              => 'integer',
        'price_monthly'   => 'integer',
        'price_yearly'    => '?integer',
        'is_custom_price' => 'boolean',
        'is_popular'      => 'boolean',
        'is_public'       => 'boolean',
        'is_active'       => 'boolean',
        'position'        => 'integer',
    ];

    public function isFree(): bool
    {
        return ! $this->attributes['is_custom_price'] && (int) $this->attributes['price_monthly'] === 0;
    }
}
