<?php

declare(strict_types=1);

namespace App\Validation;

use App\Libraries\Password;
use App\Libraries\Phone;
use App\Libraries\Rut;

/**
 * Reglas de validación propias: RUT chileno, teléfono chileno y contraseña segura.
 * Se registran en Config\Validation::$ruleSets.
 */
class YoRules
{
    public function valid_rut(?string $value = null, ?string &$error = null): bool
    {
        if ($value === null || $value === '') {
            return true; // usar junto a "required" cuando sea obligatorio
        }

        return Rut::isValid($value);
    }

    public function valid_cl_phone(?string $value = null, ?string &$error = null): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        return Phone::isValid($value);
    }

    /**
     * Uso: strong_password[email_field] (opcional: nombre del campo con el correo para comparar).
     */
    public function strong_password(?string $value, ?string $params, array $data, ?string &$error = null): bool
    {
        $context = [
            'email'      => (string) ($data['email'] ?? ''),
            'first_name' => (string) ($data['first_name'] ?? ''),
            'last_name'  => (string) ($data['last_name'] ?? ''),
        ];

        $message = Password::validate((string) $value, platform()->passwordMinLength, $context);
        if ($message !== null) {
            $error = $message;

            return false;
        }

        return true;
    }
}
