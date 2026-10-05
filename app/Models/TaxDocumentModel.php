<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `tax_documents`: boletas, facturas y notas de crédito.
 */
class TaxDocumentModel extends BaseModel
{
    protected $table         = 'tax_documents';
    protected $returnType    = \App\Entities\TaxDocument::class;
    protected $useTimestamps = true;

    protected $allowedFields = [
        'uuid',
        'payment_id',
        'user_id',
        'kind',
        'dte_code',
        'status',
        'folio',
        'net_amount',
        'vat_amount',
        'total_amount',
        'vat_rate',
        'description',
        'buyer_name',
        'buyer_tax_id_encrypted',
        'buyer_activity',
        'buyer_address',
        'buyer_commune',
        'buyer_email',
        'reference_id',
        'reason',
        'media_asset_id',
        'issued_at',
        'issued_by',
        'voided_at',
    ];
}
