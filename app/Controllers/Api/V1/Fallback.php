<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Cualquier ruta /api/v1/* que no exista responde JSON (no la página HTML 404 del sitio).
 */
class Fallback extends Controller
{
    public function notFound(): ResponseInterface
    {
        return $this->response->setStatusCode(404)->setJSON(['error' => ['code' => 'not_found', 'message' => 'Esa ruta de la API no existe. Revisa la documentación (docs/API.md).']]);
    }
}
