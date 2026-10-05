<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `jobs`.
 */
class JobModel extends BaseModel
{
    protected $table         = 'jobs';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'queue',
        'job_class',
        'payload',
        'attempts',
        'max_attempts',
        'status',
        'available_at',
        'reserved_at',
        'finished_at',
        'last_error',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'payload' => '?json-array',
    ];
}
