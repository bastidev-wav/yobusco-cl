<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `subscriptions`.
 */
class SubscriptionModel extends BaseModel
{
    protected $table         = 'subscriptions';
    protected $returnType    = \App\Entities\Subscription::class;
    protected $useTimestamps = true;

    protected $allowedFields = [
        'user_id',
        'plan_id',
        'status',
        'billing_cycle',
        'current_period_start',
        'current_period_end',
        'cancel_at_period_end',
        'auto_renew',
        'payment_method_id',
        'renewal_attempts',
        'next_renewal_attempt_at',
        'cancelled_at',
        'provider',
        'provider_subscription_id',
        'price_at_signup',
        'currency',
        'metadata',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'metadata' => '?json-array',
    ];
}
