<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Entities\User;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Controlador base de YoBusco.
 *
 * Los controladores son delgados: validan la entrada, delegan en los Services y devuelven
 * una vista, una redirección o JSON. La autorización se aplica con filtros de ruta
 * (auth, permission, verified) y se vuelve a comprobar en los servicios (propiedad de recursos).
 */
abstract class BaseController extends Controller
{
    protected ?User $user = null;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);

        $this->user = service('auth')->user();
    }

    /** Usuario autenticado (las rutas protegidas ya lo garantizan; esto es defensa en profundidad). */
    protected function requireUser(): User
    {
        if ($this->user === null) {
            throw new \CodeIgniter\Exceptions\PageNotFoundException('Inicia sesión para continuar.');
        }

        return $this->user;
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function json(array $data, int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON($data);
    }

    protected function jsonError(string $message, int $status = 422, array $extra = []): ResponseInterface
    {
        return $this->json(['ok' => false, 'error' => $message] + $extra, $status);
    }

    /** Redirección con mensaje flash (success|error|warning|info). */
    protected function backWith(string $type, string $message, ?string $fallback = null): RedirectResponse
    {
        $redirect = $fallback !== null ? redirect()->to($fallback) : redirect()->back();

        return $redirect->with($type, $message);
    }

    /** ¿La petición espera JSON? */
    protected function wantsJson(): bool
    {
        return $this->request->isAJAX() || str_contains((string) $this->request->getHeaderLine('Accept'), 'application/json');
    }

    /**
     * Valida una URL de retorno: solo rutas internas relativas (evita open redirect).
     */
    protected function safeReturnUrl(?string $url, string $default = ''): string
    {
        $url = (string) $url;

        if ($url !== '' && str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_contains($url, '\\') && ! preg_match('/[\r\n]/', $url)) {
            return site_url(ltrim($url, '/'));
        }

        return $default !== '' ? $default : site_url('cuenta');
    }

    /**
     * Valida entrada con reglas de CI4. Devuelve [datos validados, errores].
     *
     * @param array<string, string|array<string, mixed>> $rules
     * @param array<string, array<string, string>>       $messages
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    protected function validateInput(array $rules, array $messages = []): array
    {
        $validation = service('validation');
        $validation->setRules($rules, $messages);

        if ($validation->run($this->request->getPost())) {
            $data = $validation->getValidated();

            // Los campos opcionales ausentes del formulario llegan como '' (nunca como clave inexistente).
            foreach (array_keys($rules) as $field) {
                if (is_string($field) && ! str_contains($field, '*')) {
                    $data[$field] ??= '';
                }
            }

            return [$data, []];
        }

        return [[], $validation->getErrors()];
    }

    /**
     * Vista envuelta en un layout con SEO por defecto.
     *
     * @param array<string, mixed> $data
     */
    protected function page(string $view, array $data = [], array $seo = []): string
    {
        if ($seo !== []) {
            service('seo')->set($seo);
        }

        return view($view, $data);
    }
}
