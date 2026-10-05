<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\MediaAsset;
use App\Enums\ModerationVerdict;
use App\Models\BlockedImageHashModel;
use App\Models\MediaAssetModel;
use App\Services\Moderation\Image\BlockedHashProvider;
use App\Services\Moderation\Image\GoogleVisionModerationProvider;
use App\Services\Moderation\Image\ImageModerationInterface;
use App\Services\Moderation\Image\ImageModerationResult;
use App\Services\Moderation\Image\LocalImageModerationProvider;
use App\Services\Moderation\Image\RekognitionModerationProvider;
use Config\Moderation;
use Throwable;

/**
 * Orquesta la moderación de imágenes con proveedores intercambiables.
 *
 * Reglas de seguridad de diseño:
 *  - Ningún proveedor es indispensable; se combinan (gana el veredicto más severo).
 *  - Si un proveedor falla, la imagen pasa a revisión manual (fail-safe), no se aprueba.
 *  - El resultado automático nunca elimina nada de forma irreversible: bloquear solo oculta
 *    la imagen y habilita el sistema de apelación.
 */
class ImageModerationService
{
    /** Registro de proveedores disponibles: clave de `.env` => clase. */
    public const PROVIDERS = [
        'hash'  => BlockedHashProvider::class,
        'local' => LocalImageModerationProvider::class,
        'google_vision' => GoogleVisionModerationProvider::class,
        'rekognition'   => RekognitionModerationProvider::class,
    ];

    public function __construct(private readonly ?Moderation $config = null)
    {
    }

    /**
     * Ejecuta los proveedores sobre un archivo y devuelve el resultado combinado.
     *
     * @param array<string, mixed> $meta
     */
    public function analyze(string $absolutePath, array $meta = []): ImageModerationResult
    {
        $results = [];

        foreach ($this->providers() as $provider) {
            try {
                $results[] = $provider->analyze($absolutePath, $meta);
            } catch (Throwable $e) {
                log_message('error', 'Proveedor de moderación «' . $provider->name() . '» falló: ' . $e->getMessage());
                $results[] = new ImageModerationResult(ModerationVerdict::MANUAL_REVIEW, 50, [[
                    'code' => 'provider_error', 'label' => 'Falló el análisis automático (' . $provider->name() . ')',
                ]], $provider->name());
            }
        }

        return ImageModerationResult::combine($results);
    }

    /**
     * Modera un medio ya almacenado: guarda el veredicto y, si no es seguro, lo encola.
     */
    public function moderate(MediaAsset $asset): ImageModerationResult
    {
        $meta = [
            'id' => $asset->id, 'owner_id' => $asset->owner_user_id, 'sha256' => $asset->sha256, 'phash' => $asset->phash,
            'width' => $asset->width, 'height' => $asset->height, 'mime' => $asset->mime, 'bytes' => $asset->bytes, 'context' => $asset->context,
        ];

        // Los proveedores leen un archivo del disco: con almacenamiento remoto se trabaja con una copia temporal.
        $images = service('images');
        $result = $images->withLocalFile($asset, 'large', fn (string $path) => $this->analyze($path, $meta))
            ?? $images->withLocalFile($asset, 'original', fn (string $path) => $this->analyze($path, $meta))
            ?? $this->analyze('', $meta);

        $this->apply($asset, $result);

        return $result;
    }

    /**
     * Persiste el veredicto y gestiona cola/avisos.
     */
    public function apply(MediaAsset $asset, ImageModerationResult $result): void
    {
        model(MediaAssetModel::class)->update($asset->id, [
            'moderation_status' => $result->verdict->value,
            'moderation_score'  => $result->score,
            'moderation_flags'  => $result->flags,
            'moderated_at'      => now_db(),
        ]);

        if ($result->isSafe()) {
            return;
        }

        $severity = match ($result->verdict) {
            ModerationVerdict::BLOCKED       => 'critical',
            ModerationVerdict::MANUAL_REVIEW => $result->score >= 80 ? 'high' : 'medium',
            default                          => 'low',
        };

        service('moderation')->enqueue('media', $asset->id, 'Imagen ' . strtolower($result->verdict->label()), 'auto_image', $severity, $result->score, $result->flags);

        if (! $result->verdict->isVisible()) {
            service('notifications')->notify($asset->owner_user_id, 'security', [
                'title' => $result->verdict === ModerationVerdict::BLOCKED ? 'Una imagen fue bloqueada' : 'Una imagen está en revisión',
                'body'  => $result->verdict === ModerationVerdict::BLOCKED
                    ? 'No cumple nuestras políticas. Si crees que es un error, puedes apelar.'
                    : 'Un moderador la revisará pronto. Mientras tanto no será visible.',
                'url'   => site_url('cuenta/moderacion'),
            ], false);
        }
    }

    /**
     * Agrega el hash de una imagen a la lista de bloqueo (memoria de la plataforma).
     */
    public function blockHash(MediaAsset $asset, string $reason, ?int $adminId): void
    {
        $exists = model(BlockedImageHashModel::class)->where('sha256', $asset->sha256)->countAllResults();
        if ($exists === 0) {
            model(BlockedImageHashModel::class)->insert([
                'sha256' => $asset->sha256, 'phash' => $asset->phash, 'reason' => mb_substr($reason, 0, 190), 'created_by' => $adminId,
            ]);
        }
    }

    /**
     * Proveedores activos en el orden configurado.
     *
     * @return list<ImageModerationInterface>
     */
    public function providers(): array
    {
        $names = array_filter(array_map('trim', explode(',', ($this->config ?? config(Moderation::class))->imageProviders)));
        $out   = [];

        foreach ($names as $name) {
            $class = self::PROVIDERS[$name] ?? null;
            if ($class !== null) {
                $out[] = new $class();
            } else {
                log_message('warning', "Proveedor de moderación de imágenes desconocido: {$name}");
            }
        }

        return $out;
    }
}
