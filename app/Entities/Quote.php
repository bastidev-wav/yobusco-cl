<?php

declare(strict_types=1);

namespace App\Entities;

class Quote extends BaseEntity
{
    protected $dates = ['created_at', 'updated_at', 'viewed_at', 'responded_at'];

    protected $casts = [
        'id'                 => 'integer',
        'request_id'         => 'integer',
        'professional_id'    => 'integer',
        'service_listing_id' => '?integer',
        'price'              => 'float',
        'is_saved'           => 'boolean',
        'match_score'        => '?float',
    ];

    public function isOpen(): bool
    {
        return in_array($this->attributes['status'], ['sent', 'viewed', 'saved'], true);
    }

    public function isAccepted(): bool
    {
        return ($this->attributes['status'] ?? '') === 'accepted';
    }
}

