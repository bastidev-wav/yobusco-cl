<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `moderation_appeals`.
 */
class ModerationAppealModel extends BaseModel
{
    protected $table         = 'moderation_appeals';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'user_id',
        'item_type',
        'item_id',
        'moderation_queue_id',
        'message',
        'status',
        'response',
        'decided_by',
        'decided_at',
    ];
}
