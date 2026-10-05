<?php

declare(strict_types=1);

namespace App\Entities;

use App\Enums\RoleCode;

/**
 * Usuario. Los datos sensibles (hash de contraseña, RUT cifrado) nunca deben
 * volcarse a vistas ni JSON: use `publicName()` / `safeArray()`.
 *
 * @property int         $id
 * @property string      $uuid
 * @property int         $role_id
 * @property string      $email
 * @property string      $first_name
 * @property string      $last_name
 * @property string      $status
 */
class User extends BaseEntity
{
    protected $dates = [
        'created_at', 'updated_at', 'deleted_at', 'email_verified_at', 'phone_verified_at',
        'identity_verified_at', 'business_verified_at', 'terms_accepted_at', 'privacy_accepted_at',
        'last_login_at', 'deletion_requested_at', 'password_changed_at',
    ];

    protected $casts = [
        'id'               => 'integer',
        'role_id'          => 'integer',
        'marketing_opt_in' => 'boolean',
    ];

    public function fullName(): string
    {
        return trim($this->attributes['first_name'] . ' ' . $this->attributes['last_name']);
    }

    public function isActive(): bool
    {
        return ($this->attributes['status'] ?? '') === 'active';
    }

    /** Puede iniciar sesión (cuentas con eliminación programada aún pueden cancelarla). */
    public function canLogin(): bool
    {
        return in_array($this->attributes['status'] ?? '', ['active', 'pending_deletion'], true);
    }

    public function hasPassword(): bool
    {
        return ! empty($this->attributes['password_hash']);
    }

    public function isEmailVerified(): bool
    {
        return ! empty($this->attributes['email_verified_at']);
    }

    public function isPhoneVerified(): bool
    {
        return ! empty($this->attributes['phone_verified_at']);
    }

    public function isIdentityVerified(): bool
    {
        return ! empty($this->attributes['identity_verified_at']);
    }

    public function isBusinessVerified(): bool
    {
        return ! empty($this->attributes['business_verified_at']);
    }

    public function hasRut(): bool
    {
        return ! empty($this->attributes['rut_hash']);
    }

    /** Código de rol (cargado por join en AuthService). */
    public function roleCode(): string
    {
        return (string) ($this->attributes['role_code'] ?? RoleCode::USER->value);
    }

    /** Datos seguros para exponer (sin hash ni RUT). */
    public function safeArray(): array
    {
        return [
            'id'        => $this->id,
            'uuid'      => $this->uuid,
            'name'      => $this->fullName(),
            'email'     => $this->email,
            'role'      => $this->roleCode(),
            'verified'  => $this->isEmailVerified(),
        ];
    }
}
