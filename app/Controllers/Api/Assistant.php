<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Endpoints (JSON, con sesión y CSRF) del asistente con IA que usan los botones del asistente de publicación y del
 * formulario de cotización. Solo sugieren texto: no publican ni envían nada.
 */
class Assistant extends BaseController
{
    public function improveListing(): ResponseInterface
    {
        $input = (array) ($this->request->getJSON(true) ?? []);

        return $this->respond(service('aiAssistant')->improveListing($this->requireUser(), [
            'title' => $input['title'] ?? '', 'description' => $input['description'] ?? '', 'type' => $input['type'] ?? '', 'category_id' => $input['category_id'] ?? null,
        ]));
    }

    public function draftQuote(): ResponseInterface
    {
        $input   = (array) ($this->request->getJSON(true) ?? []);
        $request = service('listings')->find((int) ($input['request_id'] ?? 0));

        if ($request === null) {
            return $this->jsonError('No encontramos esa solicitud.', 404);
        }

        return $this->respond(service('aiAssistant')->draftQuote($this->requireUser(), $request));
    }

    /** @param array<string, mixed> $result */
    private function respond(array $result): ResponseInterface
    {
        if ($result['ok']) {
            unset($result['ok']);

            return $this->json(['ok' => true] + $result);
        }

        $status = match ($result['reason'] ?? '') {
            'plan', 'request' => 403, 'limit' => 429, 'input', 'policy' => 422, 'disabled', 'not_configured', 'provider' => 503, default => 502,
        };

        return $this->jsonError((string) ($result['error'] ?? 'No pudimos generar la sugerencia.'), $status, ['reason' => $result['reason'] ?? null]);
    }
}
