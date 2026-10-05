<?php

declare(strict_types=1);

namespace App\Entities;

class Conversation extends BaseEntity
{
    protected $dates = ['created_at', 'updated_at', 'last_message_at'];

    protected $casts = [
        'id'                 => 'integer',
        'listing_id'         => '?integer',
        'initiator_id'       => 'integer',
        'recipient_id'       => 'integer',
        'initiator_unread'   => 'integer',
        'recipient_unread'   => 'integer',
        'initiator_archived' => 'boolean',
        'recipient_archived' => 'boolean',
    ];

    public function hasParticipant(int $userId): bool
    {
        return (int) $this->attributes['initiator_id'] === $userId || (int) $this->attributes['recipient_id'] === $userId;
    }

    public function otherParticipantId(int $userId): int
    {
        return (int) $this->attributes['initiator_id'] === $userId
            ? (int) $this->attributes['recipient_id']
            : (int) $this->attributes['initiator_id'];
    }

    public function unreadFor(int $userId): int
    {
        return (int) $this->attributes['initiator_id'] === $userId
            ? (int) $this->attributes['initiator_unread']
            : (int) $this->attributes['recipient_unread'];
    }
}
