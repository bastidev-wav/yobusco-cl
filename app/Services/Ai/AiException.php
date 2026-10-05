<?php

declare(strict_types=1);

namespace App\Services\Ai;

use RuntimeException;

/**
 * Fallo del proveedor de IA. `getMessage()` es para el log (puede traer detalle técnico); `userMessage()` es lo que
 * se le muestra al usuario (sin detalles internos ni claves).
 */
final class AiException extends RuntimeException
{
    public function __construct(string $message, private readonly string $userMessage = 'El asistente no está disponible en este momento. Intenta de nuevo en unos minutos.', private readonly int $httpStatus = 0)
    {
        parent::__construct($message);
    }

    public function userMessage(): string
    {
        return $this->userMessage;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }
}
