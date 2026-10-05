<?php

declare(strict_types=1);

namespace App\Services\Auth;

/**
 * El proveedor social no entregó un correo (permiso denegado o cuenta sin correo confirmado).
 */
class MissingEmailException extends \RuntimeException
{
}
