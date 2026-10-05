<?php

declare(strict_types=1);

namespace App\Entities;

/**
 * Operación entre dos usuarios (cotización aceptada o venta/arriendo concretado).
 * Es el único punto desde el que se habilitan reseñas.
 */
class Deal extends BaseEntity
{
    protected $dates = ['created_at', 'updated_at', 'completed_at'];

    protected $casts = [
        'id'         => 'integer',
        'listing_id' => '?integer',
        'quote_id'   => '?integer',
        'seller_id'  => 'integer',
        'buyer_id'   => 'integer',
        'amount'     => '?float',
    ];

    public function hasParticipant(int $userId): bool
    {
        return (int) $this->attributes['seller_id'] === $userId || (int) $this->attributes['buyer_id'] === $userId;
    }

    public function counterpartOf(int $userId): int
    {
        return (int) $this->attributes['seller_id'] === $userId
            ? (int) $this->attributes['buyer_id']
            : (int) $this->attributes['seller_id'];
    }
}
