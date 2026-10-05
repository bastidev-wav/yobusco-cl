<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Entities\User;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Base de la API v1: respuestas JSON uniformes, paginación y lectura segura del cuerpo.
 *
 *   éxito  : {"data": …}  ·  {"data": [...], "meta": {"page": 1, "per_page": 20, "total": 57, "pages": 3}}
 *   error  : {"error": {"code": "validation_error", "message": "…", "fields": {"title": "…"}}}
 *
 * No extiende BaseController a propósito: la API es sin estado y no debe iniciar sesión ni crear cookies.
 */
abstract class ApiController extends Controller
{
    protected const MAX_PER_PAGE = 50;

    protected function user(): User
    {
        $user = service('apiTokens')->currentUser();
        if ($user === null) {
            throw new \RuntimeException('Petición de API sin usuario autenticado (falta el filtro apiauth).');
        }

        return $user;
    }

    /** @param array<string, mixed>|list<mixed> $data */
    protected function ok(array $data, int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['data' => $data]);
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    protected function page(array $items, int $total, int $page, int $perPage): ResponseInterface
    {
        return $this->response->setJSON(['data' => $items, 'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'pages' => max((int) ceil($total / max($perPage, 1)), 1)]]);
    }

    /** @param array<string, string> $fields */
    protected function error(int $status, string $code, string $message, array $fields = []): ResponseInterface
    {
        $error = ['code' => $code, 'message' => $message];
        if ($fields !== []) {
            $error['fields'] = $fields;
        }

        return $this->response->setStatusCode($status)->setJSON(['error' => $error]);
    }

    protected function notFound(string $what = 'El recurso'): ResponseInterface
    {
        return $this->error(404, 'not_found', "{$what} no existe o no te pertenece.");
    }

    /** @param array<string, string> $fields */
    protected function invalid(array $fields, string $message = 'Hay datos que corregir.'): ResponseInterface
    {
        return $this->error(422, 'validation_error', $message, $fields);
    }

    /**
     * Cuerpo JSON como arreglo, o null si falta o no es un objeto JSON válido.
     *
     * @return array<string, mixed>|null
     */
    protected function body(): ?array
    {
        $raw = (string) $this->request->getBody();
        if (trim($raw) === '') {
            return null;
        }

        $data = json_decode($raw, true);

        return is_array($data) && ! array_is_list($data) ? $data : null;
    }

    protected function pageNumber(): int
    {
        return max((int) $this->request->getGet('page'), 1);
    }

    protected function perPage(): int
    {
        $per = (int) ($this->request->getGet('per_page') ?? 20);

        return min(max($per, 1), self::MAX_PER_PAGE);
    }
}
