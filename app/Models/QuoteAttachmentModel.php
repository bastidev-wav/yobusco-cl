<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `quote_attachments`.
 */
class QuoteAttachmentModel extends BaseModel
{
    protected $table         = 'quote_attachments';
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'quote_id',
        'media_asset_id',
    ];
}
