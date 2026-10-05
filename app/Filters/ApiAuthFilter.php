<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Autenticación de la API v1 con token personal (Authorization: Bearer ybk_…), control de ámbito (read/write) y
 * límite de tasa por token. Nunca usa la sesión ni cookies: la API es sin estado.
 *
 * Errores en JSON con la forma {"error": {"code": "...", "message": "..."}}.
 */
class ApiAuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $this->isValidUtf8($request)) {
            return $this->error(400, 'invalid_encoding', 'Los datos deben estar codificados en UTF-8.');
        }

        $tokens = service('apiTokens');
        $auth   = $tokens->authenticate($request->getHeaderLine('Authorization'));

        if (! $auth['ok']) {
            return $this->error($auth['status'], $auth['code'], $auth['message'])->setHeader('WWW-Authenticate', 'Bearer realm="yobusco-api"');
        }

        if (! $tokens->allows($auth['token'], $request->getMethod())) {
            return $this->error(403, 'insufficient_scope', 'Este token es de solo lectura. Crea uno con ámbito de escritura para modificar datos.');
        }

        $limit     = max((int) platform()->apiRateLimitPerMinute, 1);
        $throttler = service('throttler');
        $allowed   = $throttler->check('api_' . $auth['token']['id'], $limit, MINUTE);

        if (! $allowed) {
            $retry = max($throttler->getTokenTime(), 1);

            return $this->error(429, 'rate_limited', "Superaste el límite de {$limit} solicitudes por minuto. Reintenta en {$retry} segundos.")
                ->setHeader('Retry-After', (string) $retry)->setHeader('X-RateLimit-Limit', (string) $limit)->setHeader('X-RateLimit-Remaining', '0');
        }

        $tokens->setCurrent($auth['token'], $auth['user']);
        // Se recuerda el límite para informarlo en la respuesta (after).
        $request->setHeader('X-Yb-Rate-Limit', (string) $limit);

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $limit = $request->getHeaderLine('X-Yb-Rate-Limit');
        if ($limit !== '') {
            $response->setHeader('X-RateLimit-Limit', $limit);
        }

        return $response->setHeader('Cache-Control', 'no-store')->setHeader('X-Content-Type-Options', 'nosniff');
    }

    /**
     * El filtro global `invalidchars` no corre en la API (su error no sería JSON): aquí se rechazan, con el formato
     * de error de la API, el texto mal codificado de la URL, el cuerpo (no el de las subidas multipart, que es
     * binario) y los campos de formulario.
     */
    private function isValidUtf8(RequestInterface $request): bool
    {
        $texts = [rawurldecode((string) $request->getUri()->getPath()), urldecode((string) $request->getUri()->getQuery())];

        if (! str_starts_with(strtolower($request->getHeaderLine('Content-Type')), 'multipart/')) {
            $texts[] = (string) $request->getBody();
        }

        $fields = $request instanceof \CodeIgniter\HTTP\IncomingRequest ? $request->getPost() : [];
        array_walk_recursive($fields, static function ($value, $key) use (&$texts): void {
            $texts[] = (string) $key;
            $texts[] = is_scalar($value) ? (string) $value : '';
        });

        foreach ($texts as $text) {
            if ($text !== '' && ! mb_check_encoding($text, 'UTF-8')) {
                return false;
            }
        }

        return true;
    }

    private function error(int $status, string $code, string $message): ResponseInterface
    {
        return service('response')->setStatusCode($status)->setJSON(['error' => ['code' => $code, 'message' => $message]]);
    }
}
