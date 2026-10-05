<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Entities\Payment;
use App\Services\Payments\MockPaymentGateway;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Retorno de pagos, resultado, webhook del proveedor y pasarela SANDBOX (solo desarrollo).
 *
 * Quién acredita: solo `PaymentService::settle()`, y solo con lo que el PROVEEDOR confirma (por el webhook o consultándolo
 * cuando el cliente vuelve). Los parámetros del navegador nunca se creen.
 *
 * El sandbox simula el resultado de un pago para poder probar planes, créditos y promociones sin credenciales reales.
 * Está deshabilitado en producción y deja claro en pantalla que no se cobra dinero.
 */
class Payments extends BaseController
{
    public function sandbox(string $transactionId): string
    {
        $payment = $this->ownPayment($transactionId);
        $this->ensureSandbox();

        return view('payments/sandbox', ['payment' => $payment]);
    }

    public function sandboxResolve(string $transactionId): RedirectResponse
    {
        $payment = $this->ownPayment($transactionId);
        $this->ensureSandbox();

        $outcome = (string) $this->request->getPost('outcome');
        $status  = match ($outcome) {
            'approve' => 'paid',
            'reject'  => 'failed',
            default   => 'cancelled',
        };

        $meta = ['sandbox' => true];
        if ($status === 'paid' && ! empty($payment->metadata['save_method'])) {
            // Tarjeta de prueba elegida: el sandbox entrega el "token" como lo haría un proveedor real.
            $card = (string) $this->request->getPost('card');
            $card = isset(MockPaymentGateway::CARDS[$card]) ? $card : 'ok';
            $meta['method'] = ['token' => MockPaymentGateway::tokenFor($card)] + MockPaymentGateway::CARDS[$card];
        }

        service('payments')->settle($payment->transaction_id, $status, $payment->provider_reference, $meta);

        return redirect()->to(site_url('pagos/resultado/' . $payment->transaction_id));
    }

    /**
     * Retorno desde el proveedor (GET o POST, normalmente desde OTRO sitio). No usa la sesión: la cookie de sesión no viaja
     * en un POST entre sitios. Confirma con el proveedor lo que haya pasado y redirige al resultado, que sí es una página
     * con sesión. Cualquiera puede abrir esta URL, pero solo tiene efecto lo que el proveedor afirma sobre ESTE pago.
     */
    public function back(string $transactionId): RedirectResponse
    {
        if (preg_match('/^[A-Za-z0-9-]{8,40}$/', $transactionId) === 1) {
            $params = array_merge($this->request->getGet() ?? [], $this->request->getPost() ?? []);
            service('payments')->handleReturn($transactionId, $params);
        }

        return redirect()->to(site_url('pagos/resultado/' . $transactionId));
    }

    /** Pantalla de resultado de un pago (solo su dueño). */
    public function result(string $transactionId): string
    {
        $payment = $this->ownPayment($transactionId);

        return view('payments/result', ['payment' => $payment, 'nextUrl' => $payment->purpose === 'credits' ? site_url('cuenta/creditos') : site_url('cuenta/plan')]);
    }

    /**
     * Webpay exige que el cliente llegue por POST (inscripción Oneclick): esta página envía el formulario sola. Solo la ve
     * el dueño del pago y solo si el pago aún está pendiente.
     */
    public function redirectForm(string $transactionId): ResponseInterface|string
    {
        $payment = $this->ownPayment($transactionId);
        $form    = $payment->metadata['redirect_form'] ?? null;

        if (! is_array($form) || empty($form['action']) || $payment->isFinal()) {
            return redirect()->to(site_url('pagos/resultado/' . $transactionId));
        }

        return view('payments/redirect', ['action' => (string) $form['action'], 'fields' => (array) ($form['fields'] ?? []), 'provider' => $payment->provider]);
    }

    /**
     * Webhook del proveedor: la validación (firma o consulta al proveedor) ocurre en el adaptador. Es idempotente:
     * reenviar la misma notificación no acredita dos veces. Un aviso legítimo sin acción se responde 200.
     */
    public function webhook(string $provider): ResponseInterface
    {
        if (! preg_match('/^[a-z]{2,20}$/', $provider)) {
            return $this->response->setStatusCode(404);
        }

        $raw     = (string) $this->request->getBody();
        $payload = json_decode($raw, true);
        if (! is_array($payload)) {
            $payload = $this->request->getPost() ?: [];
        }

        // Algunos proveedores (Mercado Pago) mandan el identificador en la URL: se entrega aparte, sin mezclarlo con el cuerpo.
        $query = $this->request->getGet() ?: [];
        if ($query !== []) {
            $payload['query'] = $query;
        }

        $headers = [];
        foreach ($this->request->headers() as $name => $header) {
            $headers[(string) $name] = (string) $header->getValue();
        }

        $result = service('payments')->handleNotification($provider, $payload, $headers);

        return $result['ok']
            ? $this->json(['ok' => true] + (! empty($result['ignored']) ? ['ignored' => true] : []))
            : $this->json(['ok' => false, 'error' => 'Notificación rechazada'], 400);
    }

    private function ownPayment(string $transactionId): Payment
    {
        $payment = service('payments')->find($transactionId);
        if ($payment === null || $payment->user_id !== $this->requireUser()->id) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $payment;
    }

    private function ensureSandbox(): void
    {
        if (ENVIRONMENT === 'production' || ! in_array('mock', service('payments')->enabledProviders(), true)) {
            throw PageNotFoundException::forPageNotFound();
        }
    }
}
