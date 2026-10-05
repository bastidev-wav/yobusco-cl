<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `messages`.
 */
class MessageModel extends BaseModel
{
    protected $table         = 'messages';
    protected $returnType    = \App\Entities\Message::class;
    protected $useSoftDeletes = true;
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'conversation_id',
        'sender_id',
        'type',
        'body',
        'media_asset_id',
        'payload',
        'flags',
        'read_at',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'payload' => '?json-array',
        'flags' => '?json-array',
    ];
}
