<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\Payments\MockPaymentGateway;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Retorno de pagos, webhook del proveedor y pasarela SANDBOX (solo desarrollo).
 *
 * El sandbox simula el resultado de un pago para poder probar planes, créditos y promociones
 * sin credenciales reales. Está deshabilitado en producción y deja claro en pantalla que no
 * se cobra dinero. Los resultados reales llegan por el webhook firmado del proveedor.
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

        return redirect()->to(site_url('pagos/retorno/' . $payment->transaction_id));
    }

    public function back(string $transactionId): string
    {
        $payment = $this->ownPayment($transactionId);

        return view('payments/result', ['payment' => $payment, 'nextUrl' => $payment->purpose === 'credits' ? site_url('cuenta/creditos') : site_url('cuenta/plan')]);
    }

    /**
     * Webhook del proveedor: se valida la firma/consulta dentro del adaptador del proveedor.
     * Es idempotente: reenviar la misma notificación no acredita dos veces.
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

        $headers = [];
        foreach ($this->request->headers() as $name => $header) {
            $headers[(string) $name] = (string) $header->getValue();
        }

        $result = service('payments')->handleNotification($provider, $payload, $headers);

        return $result['ok']
            ? $this->json(['ok' => true])
            : $this->json(['ok' => false, 'error' => 'Notificación rechazada'], 400);
    }

    private function ownPayment(string $transactionId): \App\Entities\Payment
    {
        $payment = service('payments')->find($transactionId);
        if ($payment === null || $payment->user_id !== $this->requireUser()->id) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $payment;
    }

    private function ensureSandbox(): void
    {
        if (ENVIRONMENT === 'production' || config('Payments')->driver !== 'mock') {
            throw PageNotFoundException::forPageNotFound();
        }
    }
}
