<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `user_blocks`.
 */
class UserBlockModel extends BaseModel
{
    protected $table         = 'user_blocks';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'user_id',
        'blocked_user_id',
        'reason',
    ];
}
