<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Asistente con IA (beneficio de plan "can_use_ai"). Usa la API de Anthropic (Claude).
 *
 * Se activa poniendo la clave en .env (NUNCA en el código):
 *   ai.apiKey = sk-ant-...
 *   ai.model  = claude-haiku-4-5-20251001      (opcional; modelo rápido y económico por defecto)
 *
 * Sin clave el asistente queda apagado y los botones no se muestran. Ver docs/INTEGRACIONES.md.
 */
class Ai extends BaseConfig
{
    /** Proveedor de modelos (hoy solo anthropic; otro se agrega implementando AiProviderInterface). */
    public string $provider = 'anthropic';

    public string $apiKey = '';

    public string $model = 'claude-haiku-4-5-20251001';

    public string $baseUrl = 'https://api.anthropic.com';

    public string $apiVersion = '2023-06-01';

    public int $maxOutputTokens = 1200;

    /** Segundos de espera máxima por respuesta. */
    public int $timeout = 30;
}
