<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Exige verificación: `verified:email` y/o `verified:phone`.
 */
class VerifiedFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $user = service('auth')->user();
        if ($user === null) {
            return (new AuthFilter())->before($request);
        }

        $needs = $arguments ?: ['email'];
        $fail  = null;

        if (in_array('email', $needs, true) && ! $user->isEmailVerified()) {
            $fail = 'Verifica tu correo electrónico para continuar.';
        } elseif (in_array('phone', $needs, true) && ! $user->isPhoneVerified()) {
            $fail = 'Verifica tu teléfono para continuar.';
        }

        if ($fail === null) {
            return null;
        }

        if ($request->isAJAX()) {
            return service('response')->setStatusCode(403)->setJSON(['ok' => false, 'error' => $fail]);
        }

        session()->setFlashdata('warning', $fail);

        return redirect()->to(site_url('cuenta/verificacion'));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}