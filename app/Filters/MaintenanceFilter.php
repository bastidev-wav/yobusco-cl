<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Modo mantenimiento (Admin > Configuración). Solo el personal con acceso al panel puede
 * navegar; el login y los webhooks de pago siguen disponibles.
 */
class MaintenanceFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        try {
            if (! service('settings')->bool('site.maintenance', false)) {
                return null;
            }

            $path = trim($request->getUri()->getPath(), '/');
            foreach (['ingresar', 'salir', 'admin', 'pagos/webhook', 'robots.txt', 'assets', 'api/health'] as $allowed) {
                if ($path === $allowed || str_starts_with($path, $allowed . '/')) {
                    return null;
                }
            }

            if (service('auth')->can('admin.access')) {
                return null;
            }

            return service('response')->setStatusCode(503)->setHeader('Retry-After', '600')
                ->setBody(view('errors/html/error_503', ['message' => (string) setting('site.maintenance_message')]));
        } catch (Throwable) {
            return null; // Si la BD no responde, no se bloquea por esta causa.
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}