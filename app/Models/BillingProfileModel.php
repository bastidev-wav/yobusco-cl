<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `billing_profiles`: datos de facturación del cliente (uno por usuario).
 */
class BillingProfileModel extends BaseModel
{
    protected $table            = 'billing_profiles';
    protected $primaryKey       = 'user_id';
    protected $useAutoIncrement = false;
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'user_id',
        'document_type',
        'tax_id_encrypted',
        'legal_name',
        'activity',
        'address',
        'commune_id',
        'email',
    ];
}
