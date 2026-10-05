<?php

declare(strict_types=1);

namespace App\Services\Payments;

use RuntimeException;

/** Notificación de pago con firma inválida o datos inconsistentes. */
class InvalidNotificationException extends RuntimeException
{
}
