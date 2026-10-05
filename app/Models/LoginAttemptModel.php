<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `login_attempts`.
 */
class LoginAttemptModel extends BaseModel
{
    protected $table         = 'login_attempts';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'identifier',
        'ip',
        'success',
        'user_agent',
    ];
}
