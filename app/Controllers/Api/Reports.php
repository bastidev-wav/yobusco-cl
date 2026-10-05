<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Crear reportes (publicaciones, usuarios, mensajes, reseñas, imágenes).
 */
class Reports extends BaseController
{
    public function create(): ResponseInterface
    {
        $user = $this->requireUser();
        $in   = $this->request->getJSON(true) ?? $this->request->getPost() ?? [];

        $result = service('reports')->create(
            $user, (string) ($in['target_type'] ?? ''), (int) ($in['target_id'] ?? 0), (string) ($in['reason'] ?? ''), isset($in['details']) ? (string) $in['details'] : null,
        );

        return $result['ok'] ? $this->json(['ok' => true]) : $this->jsonError($result['error'] ?? 'No pudimos registrar el reporte.');
    }
}
