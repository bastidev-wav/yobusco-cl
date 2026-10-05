<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `payments`.
 */
class PaymentModel extends BaseModel
{
    protected $table         = 'payments';
    protected $returnType    = \App\Entities\Payment::class;
    protected $useTimestamps = true;

    protected $allowedFields = [
        'transaction_id',
        'user_id',
        'purpose',
        'plan_id',
        'credit_package_id',
        'subscription_id',
        'provider',
        'provider_reference',
        'amount',
        'currency',
        'status',
        'paid_at',
        'failure_reason',
        'metadata',
        'ip',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'metadata' => '?json-array',
    ];
}
