<?php

declare(strict_types=1);

namespace App\Services\Payments;

use RuntimeException;

/** El proveedor elegido no tiene adaptador implementado o le faltan credenciales en `.env`. */
class GatewayNotConfiguredException extends RuntimeException
{
}
