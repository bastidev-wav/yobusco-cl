<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `business_employees`.
 */
class BusinessEmployeeModel extends BaseModel
{
    protected $table         = 'business_employees';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'business_id',
        'user_id',
        'name',
        'email',
        'job_title',
        'status',
    ];
}
