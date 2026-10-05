<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Cabeceras de seguridad complementarias a la CSP de CodeIgniter.
 */
class SecurityHeadersFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $response->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('X-Frame-Options', 'DENY')
            ->setHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->setHeader('Permissions-Policy', 'camera=(), microphone=(), payment=(), usb=(), geolocation=(self)')
            ->setHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->setHeader('X-Permitted-Cross-Domain-Policies', 'none');

        if ($request->isSecure()) {
            $response->setHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Páginas autenticadas y de cuenta: nunca se cachean en navegadores/proxies compartidos.
        $path = trim($request->getUri()->getPath(), '/');
        if (str_starts_with($path, 'cuenta') || str_starts_with($path, 'admin') || str_starts_with($path, 'publicar') || str_starts_with($path, 'api')) {
            $response->setHeader('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}