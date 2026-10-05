<?php

declare(strict_types=1);

namespace App\Services\Moderation\Image;

use Config\Moderation;

/**
 * Reglas comunes de los proveedores externos de moderación (los que envían la imagen a un tercero).
 *
 * Privacidad: solo se envían imágenes de contextos públicos (publicaciones, avatares, logos y portafolio). Las
 * imágenes de chats, cotizaciones y documentos de verificación NUNCA salen del servidor; esas las revisan los
 * proveedores locales y el equipo de moderación.
 */
trait ExternalProviderSupport
{
    private function config(): Moderation
    {
        return $this->config ?? config(Moderation::class);
    }

    /** ¿Esta imagen puede enviarse a un tercero? */
    private function mayLeaveTheServer(array $meta): bool
    {
        $allowed = array_filter(array_map('trim', explode(',', $this->config()->externalContexts)));

        return in_array((string) ($meta['context'] ?? ''), $allowed, true);
    }

    private function skipped(): ImageModerationResult
    {
        return new ImageModerationResult(\App\Enums\ModerationVerdict::SAFE, 0.0, [[
            'code' => 'external_skipped', 'label' => 'Análisis externo omitido: la imagen es privada y no sale del servidor',
        ]], $this->name());
    }

    /** @return array{0: int, 1: array<string, mixed>} código HTTP y cuerpo JSON decodificado */
    private function postJson(string $url, array $headers, string $body): array
    {
        $client   = service('curlrequest', ['timeout' => $this->config()->externalTimeout, 'http_errors' => false]);
        $response = $client->post($url, ['headers' => $headers, 'body' => $body]);

        return [(int) $response->getStatusCode(), json_decode((string) $response->getBody(), true) ?: []];
    }
}
