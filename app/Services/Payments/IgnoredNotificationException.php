<?php

declare(strict_types=1);

namespace App\Services\Payments;

use RuntimeException;

/**
 * Notificación legítima pero que no requiere acción (p. ej. un aviso de otro tipo que el proveedor envía al mismo
 * webhook). Se responde 200 para que el proveedor no la reintente.
 */
final class IgnoredNotificationException extends RuntimeException
{
}
