<?php

declare(strict_types=1);

namespace App\Entities;

/**
 * Documento tributario (boleta, factura o nota de crédito) asociado a un pago.
 */
class TaxDocument extends BaseEntity
{
    protected $dates = ['created_at', 'updated_at', 'issued_at', 'voided_at'];

    protected $casts = [
        'id'             => 'integer',
        'payment_id'     => 'integer',
        'user_id'        => 'integer',
        'dte_code'       => 'integer',
        'folio'          => '?integer',
        'net_amount'     => 'integer',
        'vat_amount'     => 'integer',
        'total_amount'   => 'integer',
        'vat_rate'       => 'float',
        'reference_id'   => '?integer',
        'media_asset_id' => '?integer',
        'issued_by'      => '?integer',
    ];

    public function isPending(): bool
    {
        return ($this->attributes['status'] ?? '') === 'pending';
    }

    public function isIssued(): bool
    {
        return ($this->attributes['status'] ?? '') === 'issued';
    }

    public function isCreditNote(): bool
    {
        return ($this->attributes['kind'] ?? '') === 'nota_credito';
    }

    /** «Boleta electrónica», «Factura electrónica» o «Nota de crédito electrónica». */
    public function label(): string
    {
        return match ($this->attributes['kind'] ?? '') {
            'factura'      => 'Factura electrónica',
            'nota_credito' => 'Nota de crédito electrónica',
            default        => 'Boleta electrónica',
        };
    }
}
