<?php

declare(strict_types=1);

namespace App\Entities;

class Payment extends BaseEntity
{
    protected $dates = ['created_at', 'updated_at', 'paid_at'];

    protected $casts = [
        'id'                => 'integer',
        'user_id'           => 'integer',
        'plan_id'           => '?integer',
        'credit_package_id' => '?integer',
        'subscription_id'   => '?integer',
        'amount'            => 'float',
    ];

    public function isPaid(): bool
    {
        return ($this->attributes['status'] ?? '') === 'paid';
    }

    public function isFinal(): bool
    {
        return in_array($this->attributes['status'], ['paid', 'failed', 'cancelled', 'refunded'], true);
    }
}

