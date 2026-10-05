<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `user_consents`.
 */
class UserConsentModel extends BaseModel
{
    protected $table         = 'user_consents';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'user_id',
        'consent_type',
        'version',
        'granted',
        'ip',
        'user_agent',
    ];
}
