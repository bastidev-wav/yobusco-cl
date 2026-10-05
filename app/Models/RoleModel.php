<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `roles`.
 */
class RoleModel extends BaseModel
{
    protected $table         = 'roles';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'code',
        'name',
        'description',
        'is_staff',
        'level',
    ];
}
