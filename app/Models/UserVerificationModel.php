<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `user_verifications`.
 */
class UserVerificationModel extends BaseModel
{
    protected $table         = 'user_verifications';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'user_id',
        'type',
        'target',
        'token_hash',
        'code_hash',
        'attempts',
        'status',
        'expires_at',
        'verified_at',
        'evidence_media_id',
        'notes',
        'reviewed_by',
        'reviewed_at',
        'ip',
    ];
}
