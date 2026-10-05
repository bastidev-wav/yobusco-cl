<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\MediaAssetModel;

/**
 * Ejecuta la moderación automática de una imagen y, si queda visible, intenta publicar
 * las publicaciones que la esperaban.
 */
class ModerateImageJob implements JobInterface
{
    public function handle(array $payload): void
    {
        $asset = model(MediaAssetModel::class)->find((int) ($payload['media_id'] ?? 0));
        if ($asset === null || ! empty($asset->raw('deleted_at'))) {
            return;
        }

        service('imageModeration')->moderate($asset);
    }
}