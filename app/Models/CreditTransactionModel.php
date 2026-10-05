<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `credit_transactions`.
 */
class CreditTransactionModel extends BaseModel
{
    protected $table         = 'credit_transactions';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'user_id',
        'type',
        'amount',
        'balance_after',
        'description',
        'reference_type',
        'reference_id',
        'payment_id',
        'created_by',
    ];
}
