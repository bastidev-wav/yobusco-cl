<?php

declare(strict_types=1);

namespace App\Entities;

class Notification extends BaseEntity
{
    protected $dates = ['created_at', 'read_at', 'emailed_at'];

    protected $casts = [
        'id'      => 'integer',
        'user_id' => 'integer',
    ];

    public function isRead(): bool
    {
        return ! empty($this->attributes['read_at']);
    }
}

