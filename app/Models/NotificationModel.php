<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `notifications`.
 */
class NotificationModel extends BaseModel
{
    protected $table         = 'notifications';
    protected $returnType    = \App\Entities\Notification::class;
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'user_id',
        'type',
        'title',
        'body',
        'url',
        'data',
        'read_at',
        'emailed_at',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'data' => '?json-array',
    ];
}
