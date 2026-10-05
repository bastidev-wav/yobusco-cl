<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * GET /api/v1/me: quién es el dueño del token, su plan y cuánto le queda de cada cupo.
 */
class Me extends ApiController
{
    public function index(): ResponseInterface
    {
        $user  = $this->user();
        $token = service('apiTokens')->currentToken();
        $plan  = service('plans')->planFor($user->id);
        $gate  = service('featureGate');

        $limit = static fn (int $value): ?int => $value === \Config\Features::UNLIMITED ? null : $value;

        return $this->ok([
            'id' => $user->id, 'uuid' => $user->uuid, 'name' => $user->fullName(), 'email' => $user->email, 'role' => $user->roleCode(),
            'plan' => ['code' => $plan->code, 'name' => $plan->name],
            'limits' => [
                'active_listings' => ['used' => $gate->activeListingsCount($user->id), 'limit' => $limit($gate->limit($user->id, 'max_active_listings'))],
                'images_per_listing' => $gate->maxImages($user->id),
                'featured_listings' => $limit($gate->limit($user->id, 'max_featured_listings')),
            ],
            'token' => ['name' => $token['name'], 'scope' => $token['scope'], 'rate_limit_per_minute' => (int) platform()->apiRateLimitPerMinute],
        ]);
    }
}
