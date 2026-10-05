<?php

declare(strict_types=1);

namespace App\Entities;

class Message extends BaseEntity
{
    protected $dates = ['created_at', 'deleted_at', 'read_at'];

    protected $casts = [
        'id'              => 'integer',
        'conversation_id' => 'integer',
        'sender_id'       => 'integer',
        'media_asset_id'  => '?integer',
    ];

    public function isSystem(): bool
    {
        return ($this->attributes['type'] ?? '') === 'system';
    }
}

