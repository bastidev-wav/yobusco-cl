<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\MediaAssetModel;

/**
 * Genera las variantes (large/medium/thumb) de una imagen y encola su moderación.
 */
class ResizeImageJob implements JobInterface
{
    public function handle(array $payload): void
    {
        $asset = model(MediaAssetModel::class)->find((int) ($payload['media_id'] ?? 0));
        if ($asset === null || ! empty($asset->raw('deleted_at'))) {
            return;
        }

        if (! service('images')->processVariants($asset)) {
            throw new \RuntimeException('No se pudieron generar las variantes de la imagen #' . $asset->id);
        }

        service('queue')->dispatch(ModerateImageJob::class, ['media_id' => $asset->id], 'images');
    }
}