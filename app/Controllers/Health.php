<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Comprobación de salud para monitoreo (balanceadores, UptimeRobot, etc.).
 * Responde 200 si la base de datos contesta y 503 si no. Nunca expone detalles internos.
 */
class Health extends BaseController
{
    public function index(): ResponseInterface
    {
        try {
            db_connect()->query('SELECT 1');
            $ok = true;
        } catch (Throwable $e) {
            log_message('error', 'Health check falló: ' . $e->getMessage());
            $ok = false;
        }

        return $this->response->setHeader('Cache-Control', 'no-store')
            ->setStatusCode($ok ? 200 : 503)
            ->setJSON(['status' => $ok ? 'ok' : 'degraded']);
    }
}
