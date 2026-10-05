<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `moderation_queue`.
 */
class ModerationQueueModel extends BaseModel
{
    protected $table         = 'moderation_queue';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'item_type',
        'item_id',
        'reason',
        'source',
        'severity',
        'score',
        'flags',
        'status',
        'assigned_to',
        'decision_note',
        'decided_by',
        'decided_at',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'flags' => '?json-array',
    ];
}
