<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `permissions`.
 */
class PermissionModel extends BaseModel
{
    protected $table         = 'permissions';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'code',
        'name',
        'group_name',
        'description',
    ];
}
