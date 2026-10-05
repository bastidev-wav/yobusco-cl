<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `role_permissions`.
 */
class RolePermissionModel extends BaseModel
{
    protected $table         = 'role_permissions';
    protected $primaryKey    = 'role_id';
    protected $useAutoIncrement = false;
    protected $useTimestamps = false;

    protected $allowedFields = [
        'role_id',
        'permission_id',
    ];
}
