<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `remember_tokens`.
 */
class RememberTokenModel extends BaseModel
{
    protected $table         = 'remember_tokens';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'user_id',
        'selector',
        'validator_hash',
        'user_agent',
        'ip',
        'expires_at',
        'last_used_at',
    ];
}
