<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `users`.
 */
class UserModel extends BaseModel
{
    protected $table         = 'users';
    protected $returnType    = \App\Entities\User::class;
    protected $useSoftDeletes = true;
    protected $useTimestamps = true;

    protected $allowedFields = [
        'uuid',
        'role_id',
        'email',
        'email_verified_at',
        'phone',
        'phone_verified_at',
        'password_hash',
        'password_changed_at',
        'first_name',
        'last_name',
        'status',
        'rut_enc',
        'rut_hash',
        'identity_verified_at',
        'business_verified_at',
        'terms_accepted_at',
        'privacy_accepted_at',
        'marketing_opt_in',
        'suspended_reason',
        'last_login_at',
        'last_login_ip',
        'deletion_requested_at',
    ];
}
