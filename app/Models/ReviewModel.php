<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `reviews`.
 */
class ReviewModel extends BaseModel
{
    protected $table         = 'reviews';
    protected $returnType    = \App\Entities\Review::class;
    protected $useTimestamps = true;

    protected $allowedFields = [
        'deal_id',
        'listing_id',
        'reviewer_id',
        'reviewee_id',
        'rating',
        'communication',
        'compliance',
        'quality',
        'price',
        'experience',
        'comment',
        'status',
        'reply',
        'replied_at',
    ];
}
