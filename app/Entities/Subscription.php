<?php

declare(strict_types=1);

namespace App\Entities;

class Subscription extends BaseEntity
{
    protected $dates = ['created_at', 'updated_at', 'current_period_start', 'current_period_end', 'cancelled_at', 'next_renewal_attempt_at'];

    protected $casts = [
        'id'                   => 'integer',
        'user_id'              => 'integer',
        'plan_id'              => 'integer',
        'cancel_at_period_end' => 'boolean',
        'auto_renew'           => 'boolean',
        'payment_method_id'    => '?integer',
        'renewal_attempts'     => 'integer',
        'price_at_signup'      => 'integer',
    ];

    /** Días después del vencimiento en que un plan con renovación automática conserva sus beneficios mientras se reintenta el cobro. */
    public const RENEWAL_GRACE_DAYS = 10;

    public function isActive(): bool
    {
        if (! in_array($this->attributes['status'], ['active', 'trialing', 'past_due'], true)) {
            return false;
        }

        if (empty($this->attributes['current_period_end'])) {
            return true;
        }

        $end = strtotime((string) $this->attributes['current_period_end']);
        if ($end > time()) {
            return true;
        }

        // Cobro automático en curso: el cliente no pierde sus beneficios por un rechazo pasajero. La gracia termina cuando
        // se agotan los reintentos (el cobro desactiva auto_renew) y, por seguridad, a los RENEWAL_GRACE_DAYS días.
        return ! empty($this->attributes['auto_renew']) && empty($this->attributes['cancel_at_period_end']) && $end + self::RENEWAL_GRACE_DAYS * 86400 > time();
    }
}

