<?php

declare(strict_types=1);

namespace App\Entities;

class Review extends BaseEntity
{
    protected $dates = ['created_at', 'updated_at', 'replied_at'];

    protected $casts = [
        'id'            => 'integer',
        'deal_id'       => 'integer',
        'listing_id'    => '?integer',
        'reviewer_id'   => 'integer',
        'reviewee_id'   => 'integer',
        'rating'        => 'integer',
        'communication' => '?integer',
        'compliance'    => '?integer',
        'quality'       => '?integer',
        'price'         => '?integer',
        'experience'    => '?integer',
    ];
}
