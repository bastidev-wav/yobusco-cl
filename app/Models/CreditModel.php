<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `credits`.
 */
class CreditModel extends BaseModel
{
    protected $table         = 'credits';
    protected $primaryKey    = 'user_id';
    protected $useAutoIncrement = false;
    protected $useTimestamps = true;

    protected $allowedFields = [
        'user_id',
        'balance',
        'lifetime_earned',
        'lifetime_spent',
    ];
}
