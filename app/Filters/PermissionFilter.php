<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Autorización por permiso: `permission:admin.access` (basta con tener TODOS los indicados).
 * Es la defensa real; ocultar botones en la vista nunca reemplaza esta validación.
 */
class PermissionFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $auth = service('auth');

        if (! $auth->check()) {
            return (new AuthFilter())->before($request);
        }

        foreach ((array) $arguments as $permission) {
            if (! $auth->can((string) $permission)) {
                service('audit')->log('access_denied', null, null, [], [], ['permission' => $permission, 'path' => $request->getUri()->getPath()]);

                if ($request->isAJAX() || str_contains((string) $request->getHeaderLine('Accept'), 'application/json')) {
                    return service('response')->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'No tienes permiso para esta acción.']);
                }

                return service('response')->setStatusCode(403)->setBody(view('errors/html/error_403', ['message' => 'No tienes permiso para acceder a esta sección.']));
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}