<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `user_mfa`: segundo factor (TOTP) por usuario.
 */
class UserMfaModel extends BaseModel
{
    protected $table            = 'user_mfa';
    protected $primaryKey       = 'user_id';
    protected $useAutoIncrement = false;
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'user_id',
        'secret_encrypted',
        'enabled_at',
        'last_used_step',
        'recovery_codes',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'recovery_codes' => '?json-array',
    ];
}
