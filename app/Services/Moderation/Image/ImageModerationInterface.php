<?php

declare(strict_types=1);

namespace App\Services\Moderation\Image;

/**
 * Proveedor de moderación de imágenes. Es intercambiable: el sistema combina varios
 * proveedores (gana el veredicto más severo) y ninguno es indispensable.
 *
 * Para agregar uno externo (AWS Rekognition, Google Vision SafeSearch, Sightengine, etc.):
 *  1. Implemente esta interfaz en `app/Services/Moderation/Image/`.
 *  2. Regístrelo en `ImageModerationService::PROVIDERS`.
 *  3. Agregue su clave a `moderation.imageProviders` en `.env` (orden de ejecución).
 * Las credenciales van en `.env`, nunca en el código.
 */
interface ImageModerationInterface
{
    /** Clave corta del proveedor (la que se usa en `moderation.imageProviders`). */
    public function name(): string;

    /**
     * @param string               $path Ruta absoluta del archivo (la imagen ya fue validada y re-codificada)
     * @param array<string, mixed> $meta sha256, width, height, mime, bytes
     */
    public function analyze(string $path, array $meta = []): ImageModerationResult;
}
