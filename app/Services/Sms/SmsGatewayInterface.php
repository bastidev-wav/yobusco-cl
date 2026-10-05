<?php

declare(strict_types=1);

namespace App\Services\Sms;

/**
 * Proveedor de SMS (verificación de teléfono). Intercambiable.
 */
interface SmsGatewayInterface
{
    /**
     * @param string $to      Número en formato E.164 (+569XXXXXXXX)
     * @param string $message Texto del SMS
     */
    public function send(string $to, string $message): void;

    /** Nombre del driver (para auditoría y UI de administración). */
    public function name(): string;
}
