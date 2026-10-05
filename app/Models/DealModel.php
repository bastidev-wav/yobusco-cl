<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `deals`.
 */
class DealModel extends BaseModel
{
    protected $table         = 'deals';
    protected $returnType    = \App\Entities\Deal::class;
    protected $useTimestamps = true;

    protected $allowedFields = [
        'listing_id',
        'quote_id',
        'seller_id',
        'buyer_id',
        'amount',
        'currency',
        'status',
        'completed_at',
    ];
}
