<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `conversations`.
 */
class ConversationModel extends BaseModel
{
    protected $table         = 'conversations';
    protected $returnType    = \App\Entities\Conversation::class;
    protected $useTimestamps = true;

    protected $allowedFields = [
        'listing_id',
        'initiator_id',
        'recipient_id',
        'status',
        'last_message_id',
        'last_message_at',
        'last_message_preview',
        'initiator_unread',
        'recipient_unread',
        'initiator_archived',
        'recipient_archived',
    ];
}
