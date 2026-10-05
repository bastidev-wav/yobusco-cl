<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `audit_logs`.
 */
class AuditLogModel extends BaseModel
{
    protected $table         = 'audit_logs';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'actor_id',
        'actor_role',
        'action',
        'entity_type',
        'entity_id',
        'ip',
        'user_agent',
        'old_values',
        'new_values',
        'metadata',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'old_values' => '?json-array',
        'new_values' => '?json-array',
        'metadata' => '?json-array',
    ];
}
