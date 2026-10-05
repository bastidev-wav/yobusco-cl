<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Limitador de tasa (token bucket sobre la caché): `throttle:LIMITE,SEGUNDOS`.
 * La clave combina IP + ruta + usuario. Responde 429 con cabecera Retry-After.
 */
class ThrottleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $limit  = (int) ($arguments[0] ?? 60);
        $window = (int) ($arguments[1] ?? 60);

        $key = 'rl_' . md5($request->getIPAddress() . '|' . strtolower($request->getMethod()) . '|' . $request->getUri()->getPath() . '|' . (service('auth')->id() ?? 0));

        $throttler = service('throttler');
        if ($throttler->check($key, $limit, $window)) {
            return null;
        }

        $retry    = max($throttler->getTokenTime(), 1);
        $response = service('response')->setStatusCode(429)->setHeader('Retry-After', (string) $retry);

        if ($request->isAJAX() || str_contains((string) $request->getHeaderLine('Accept'), 'application/json')) {
            return $response->setJSON(['ok' => false, 'error' => 'Demasiadas solicitudes. Intenta de nuevo en ' . $retry . ' segundos.']);
        }

        return $response->setBody(view('errors/html/error_429', ['retry' => $retry]));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}