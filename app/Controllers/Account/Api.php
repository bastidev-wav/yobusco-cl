<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use App\Services\WebhookService;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * API e integraciones: tokens personales y webhooks (plan con acceso por API).
 * Los secretos (token completo, secreto de firma) se muestran UNA sola vez, justo después de crearlos.
 */
class Api extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'API e integraciones', 'noindex' => true]);

        $tokens   = service('apiTokens');
        $webhooks = service('webhooks');
        $allowed  = $tokens->canUse($user->id);

        $endpoints = $allowed ? $webhooks->endpointsFor($user->id) : [];
        foreach ($endpoints as &$endpoint) {
            $endpoint['deliveries'] = $webhooks->deliveriesFor($user->id, (int) $endpoint['id'], 6);
        }
        unset($endpoint);

        return view('account/api', [
            'allowed' => $allowed, 'plan' => service('plans')->planFor($user->id), 'tokens' => $allowed ? $tokens->forUser($user->id) : [],
            'endpoints' => $endpoints, 'events' => WebhookService::EVENTS, 'rateLimit' => (int) platform()->apiRateLimitPerMinute,
            'newToken' => session()->getFlashdata('api_token_new'), 'newSecret' => session()->getFlashdata('webhook_secret_new'),
            'baseUrl' => rtrim(site_url('api/v1'), '/'),
        ]);
    }

    public function createToken(): RedirectResponse
    {
        $user   = $this->requireUser();
        $days   = (int) $this->request->getPost('expires_days');
        $result = service('apiTokens')->create($user, (string) $this->request->getPost('name'), (string) $this->request->getPost('scope'), $days > 0 ? min($days, 3650) : null);

        if (! $result['ok']) {
            return $this->backWith('error', $result['error'], site_url('cuenta/api'));
        }

        session()->setFlashdata('api_token_new', $result['token']);

        return $this->backWith('success', 'Token creado. Cópialo ahora: no volveremos a mostrarlo.', site_url('cuenta/api'));
    }

    public function revokeToken(int $id): RedirectResponse
    {
        return service('apiTokens')->revoke($this->requireUser()->id, $id)
            ? $this->backWith('success', 'Token revocado. Deja de funcionar de inmediato.', site_url('cuenta/api'))
            : $this->backWith('error', 'No encontramos ese token.', site_url('cuenta/api'));
    }

    public function createWebhook(): RedirectResponse
    {
        $user   = $this->requireUser();
        $result = service('webhooks')->register($user, (string) $this->request->getPost('url'), (array) $this->request->getPost('events'));

        if (! $result['ok']) {
            return $this->backWith('error', $result['error'], site_url('cuenta/api'));
        }

        session()->setFlashdata('webhook_secret_new', ['id' => $result['id'], 'secret' => $result['secret']]);

        return $this->backWith('success', 'Destino creado. Copia el secreto de firma ahora: no volveremos a mostrarlo.', site_url('cuenta/api'));
    }

    /** @param string $action eliminar | reactivar | secreto | probar */
    public function webhookAction(int $id, string $action): RedirectResponse
    {
        $user = $this->requireUser();
        $back = site_url('cuenta/api');
        $hooks = service('webhooks');

        switch ($action) {
            case 'eliminar':
                return $hooks->delete($user->id, $id) ? $this->backWith('success', 'Destino eliminado.', $back) : $this->backWith('error', 'No encontramos ese destino.', $back);

            case 'reactivar':
                $result = $hooks->reactivate($user->id, $id);

                return $result['ok'] ? $this->backWith('success', 'Destino reactivado.', $back) : $this->backWith('error', $result['error'], $back);

            case 'secreto':
                $secret = $hooks->rotateSecret($user->id, $id);
                if ($secret === null) {
                    return $this->backWith('error', 'No encontramos ese destino.', $back);
                }
                session()->setFlashdata('webhook_secret_new', ['id' => $id, 'secret' => $secret]);

                return $this->backWith('success', 'Secreto nuevo generado. El anterior dejó de servir; cópialo ahora.', $back);

            case 'probar':
                if (! array_filter($hooks->endpointsFor($user->id), static fn (array $e): bool => (int) $e['id'] === $id)) {
                    return $this->backWith('error', 'No encontramos ese destino.', $back);
                }
                $sent = $hooks->dispatch($user->id, 'ping', ['message' => 'Prueba de YoBusco', 'endpoint_id' => $id], $id);

                return $this->backWith($sent > 0 ? 'success' : 'warning', $sent > 0 ? 'Enviamos un evento de prueba (ping). Revisa abajo cómo respondió tu servidor.' : 'El destino está desactivado.', $back);
        }

        return $this->backWith('error', 'Acción desconocida.', $back);
    }
}
