<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Exige sesión iniciada. Si no la hay: 401 JSON para AJAX o redirección al login
 * recordando a dónde volver (solo rutas internas).
 */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (service('auth')->check()) {
            return null;
        }

        if ($request->isAJAX() || str_contains((string) $request->getHeaderLine('Accept'), 'application/json')) {
            return service('response')->setStatusCode(401)->setJSON(['ok' => false, 'error' => 'Inicia sesión para continuar.', 'login' => site_url('ingresar')]);
        }

        $back = '/' . ltrim($request->getUri()->getPath(), '/');
        $query = $request->getUri()->getQuery();
        session()->setFlashdata('info', 'Inicia sesión para continuar.');

        return redirect()->to(site_url('ingresar') . '?volver=' . rawurlencode($back . ($query !== '' ? '?' . $query : '')));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}