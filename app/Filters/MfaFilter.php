<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Obliga al personal con acceso al panel a tener la verificación en dos pasos activa (ajuste
 * security.require_2fa_staff). Quien no la tiene es llevado a configurarla antes de entrar.
 * La sesión de quien sí la tiene solo existe si ya pasó el segundo factor al iniciar sesión.
 */
class MfaFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $user = service('auth')->user();
        if ($user === null) {
            return null;   // lo resuelve el filtro de autenticación
        }

        $mfa = service('mfa');
        if (! $mfa->requiredFor($user) || $mfa->isEnabled($user->id)) {
            return null;
        }

        if ($request->isAJAX() || str_contains((string) $request->getHeaderLine('Accept'), 'application/json')) {
            return service('response')->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Activa la verificación en dos pasos para usar el panel.', 'setup' => site_url('cuenta/seguridad/2fa')]);
        }

        session()->setFlashdata('warning', 'Para entrar al panel de administración debes activar la verificación en dos pasos.');

        return redirect()->to(site_url('cuenta/seguridad/2fa'));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
