<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla api_tokens: tokens personales de la API (solo el hash).
 */
class ApiTokenModel extends BaseModel
{
    protected $table         = 'api_tokens';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'user_id',
        'name',
        'token_prefix',
        'token_hash',
        'scope',
        'last_used_at',
        'last_used_ip',
        'expires_at',
        'revoked_at',
    ];
}
