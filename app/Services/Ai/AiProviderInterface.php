<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Proveedor de modelos de lenguaje. Intercambiable: el asistente solo conoce esta interfaz.
 * Para otro proveedor (OpenAI, Gemini…) implementa esta interfaz y regístralo en Config\Services::aiProvider().
 */
interface AiProviderInterface
{
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * @throws AiException si el proveedor falla (el mensaje es apto para registrar; ->userMessage() para mostrar)
     */
    public function complete(string $system, string $userMessage, int $maxTokens): AiCompletion;
}
