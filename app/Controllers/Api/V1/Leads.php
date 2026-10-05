<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * GET /api/v1/leads: solicitudes abiertas que coinciden con las ofertas del dueño del token (si su plan incluye
 * avisos de coincidencias), ordenadas por puntaje de compatibilidad.
 */
class Leads extends ApiController
{
    public function index(): ResponseInterface
    {
        $user = $this->user();

        if (! service('featureGate')->canReceiveLeads($user->id)) {
            return $this->error(403, 'plan_required', 'Tu plan no incluye avisos de solicitudes que coinciden.');
        }

        $leads = service('matching')->leadsFor($user->id, $this->perPage());

        return $this->ok(array_map(static fn (array $lead): array => [
            'score' => round((float) $lead['score'], 1), 'matched_offer_id' => $lead['offer_id'] ?? null,
            'request' => service('apiListings')->presentPublic($lead['listing']),
        ], $leads));
    }
}
