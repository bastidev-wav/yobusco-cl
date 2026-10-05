<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `reports`.
 */
class ReportModel extends BaseModel
{
    protected $table         = 'reports';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'reporter_id',
        'target_type',
        'target_id',
        'reason',
        'details',
        'status',
        'resolved_by',
        'resolution_note',
        'resolved_at',
    ];
}
