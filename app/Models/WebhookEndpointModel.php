<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla webhook_endpoints: destinos de webhooks salientes.
 */
class WebhookEndpointModel extends BaseModel
{
    protected $table         = 'webhook_endpoints';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'user_id',
        'url',
        'secret_encrypted',
        'events',
        'is_active',
        'consecutive_failures',
        'last_status',
        'last_delivery_at',
        'disabled_at',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'events' => 'json-array',
    ];
}
