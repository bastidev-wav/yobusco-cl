<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\MediaAssetModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Estado de procesamiento de una imagen (solo su dueño): el cargador consulta hasta que
 * existan las variantes y termine la moderación automática.
 */
class Media extends BaseController
{
    public function status(string $uuid): ResponseInterface
    {
        $asset = model(MediaAssetModel::class)->where('uuid', $uuid)->first();

        if ($asset === null || $asset->owner_user_id !== $this->requireUser()->id) {
            return $this->jsonError('Archivo no encontrado.', 404);
        }

        return $this->json([
            'ok' => true, 'ready' => ! empty($asset->raw('thumb_path')), 'status' => $asset->moderation_status,
            'url' => ! empty($asset->raw('thumb_path')) ? site_url('media/' . $asset->uuid . '/thumb') : null,
        ]);
    }
}
