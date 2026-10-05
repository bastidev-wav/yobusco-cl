<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * Registra la elección de cookies (el navegador ya guardó la cookie `yb_consent`).
 * Si hay sesión, queda constancia del consentimiento con versión, IP y fecha.
 */
class Consent extends BaseController
{
    public function save(): ResponseInterface
    {
        $payload   = $this->request->getJSON(true) ?? [];
        $analytics = ! empty($payload['analytics']);

        if ($this->user !== null) {
            service('users')->recordConsent($this->user->id, 'cookies_analytics', $analytics, '2026-10');
        }

        return $this->json(['ok' => true]);
    }
}
