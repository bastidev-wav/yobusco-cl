<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `social_accounts`.
 */
class SocialAccountModel extends BaseModel
{
    protected $table         = 'social_accounts';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'user_id',
        'provider',
        'provider_user_id',
        'email',
    ];
}
