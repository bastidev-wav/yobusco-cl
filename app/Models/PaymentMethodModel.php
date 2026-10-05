<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla payment_methods: medios de pago guardados (token del proveedor cifrado, marca y últimos 4 dígitos).
 */
class PaymentMethodModel extends BaseModel
{
    protected $table          = 'payment_methods';
    protected $useTimestamps  = true;
    protected $useSoftDeletes = true;

    protected $allowedFields = [
        'user_id',
        'provider',
        'token_encrypted',
        'token_hash',
        'brand',
        'last4',
        'exp_month',
        'exp_year',
    ];
}
