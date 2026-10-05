<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `blocked_image_hashes`.
 */
class BlockedImageHashModel extends BaseModel
{
    protected $table         = 'blocked_image_hashes';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'sha256',
        'phash',
        'reason',
        'created_by',
    ];
}
