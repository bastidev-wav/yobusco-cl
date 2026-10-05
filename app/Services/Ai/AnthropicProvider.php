<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Config\Ai;
use Throwable;

/**
 * Claude (Anthropic) por la API Messages: POST {baseUrl}/v1/messages con la clave en la cabecera x-api-key.
 * Referencia: https://docs.anthropic.com/en/api/messages
 */
class AnthropicProvider implements AiProviderInterface
{
    public function __construct(private readonly ?Ai $config = null)
    {
    }

    public function name(): string
    {
        return 'anthropic';
    }

    public function isConfigured(): bool
    {
        return $this->config()->apiKey !== '';
    }

    public function complete(string $system, string $userMessage, int $maxTokens): AiCompletion
    {
        $config = $this->config();
        if (! $this->isConfigured()) {
            throw new AiException('Falta ai.apiKey en .env.');
        }

        $client = service('curlrequest', ['timeout' => $config->timeout, 'http_errors' => false]);

        try {
            $response = $client->post(rtrim($config->baseUrl, '/') . '/v1/messages', [
                'headers' => ['x-api-key' => $config->apiKey, 'anthropic-version' => $config->apiVersion, 'content-type' => 'application/json'],
                'json'    => [
                    'model' => $config->model, 'max_tokens' => $maxTokens, 'system' => $system,
                    'messages' => [['role' => 'user', 'content' => $userMessage]],
                ],
            ]);
        } catch (Throwable $e) {
            throw new AiException('No se pudo conectar con Anthropic: ' . $e->getMessage(), 'No pudimos conectar con el asistente. Intenta de nuevo en unos minutos.');
        }

        $status = (int) $response->getStatusCode();
        $body   = json_decode((string) $response->getBody(), true);
        $body   = is_array($body) ? $body : [];

        if ($status !== 200) {
            $detail = (string) ($body['error']['type'] ?? 'error') . ': ' . (string) ($body['error']['message'] ?? 'sin detalle');

            throw new AiException("Anthropic respondió {$status} ({$detail})", match (true) {
                $status === 429, $status === 529 => 'El asistente está con mucha demanda. Intenta de nuevo en unos minutos.',
                $status === 401, $status === 403 => 'El asistente no está disponible en este momento.',   // clave mala o sin permisos: se corrige en el servidor
                $status === 400, $status === 413 => 'El texto es demasiado largo o no se pudo procesar. Acórtalo e intenta de nuevo.',
                default                          => 'El asistente no está disponible en este momento. Intenta de nuevo en unos minutos.',
            }, $status);
        }

        $text = '';
        foreach ((array) ($body['content'] ?? []) as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text .= (string) ($block['text'] ?? '');
            }
        }

        if (trim($text) === '') {
            throw new AiException('Anthropic devolvió una respuesta sin texto (stop_reason: ' . ($body['stop_reason'] ?? '?') . ').');
        }

        return new AiCompletion(trim($text), (string) ($body['model'] ?? $config->model), (int) ($body['usage']['input_tokens'] ?? 0), (int) ($body['usage']['output_tokens'] ?? 0));
    }

    private function config(): Ai
    {
        return $this->config ?? config(Ai::class);
    }
}
