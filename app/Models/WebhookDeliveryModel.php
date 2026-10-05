<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla webhook_deliveries: registro de cada entrega (y sus reintentos).
 */
class WebhookDeliveryModel extends BaseModel
{
    protected $table         = 'webhook_deliveries';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'endpoint_id',
        'event_uuid',
        'event',
        'payload',
        'status',
        'attempts',
        'response_status',
        'response_excerpt',
        'delivered_at',
    ];
}
