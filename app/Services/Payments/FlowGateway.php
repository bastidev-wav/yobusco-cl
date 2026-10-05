<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Entities\Payment;
use Config\Payments;
use RuntimeException;

/**
 * Flow (https://www.flow.cl, API REST).
 *
 * Todas las solicitudes llevan `apiKey` y una firma `s`: HMAC-SHA256 con la clave secreta sobre los parámetros ordenados
 * alfabéticamente y concatenados como «nombrevalor» (sin la propia `s`).
 *
 * Pago único:
 *   1. createCheckout: POST payment/create → {url, token, flowOrder}; el cliente va a `url?token=<token>`.
 *   2. Flow llama por POST a `urlConfirmation` (server a server) con `token`, y el navegador vuelve por POST a
 *      `urlReturn` con el mismo `token`. En ambos casos se consulta payment/getStatus (con nuestras credenciales) y se
 *      exige que `commerceOrder` sea el de este pago. status: 1 pendiente · 2 pagada · 3 rechazada · 4 anulada.
 *
 * Renovación automática: customer/create + customer/register (el cliente registra su tarjeta en Flow; el token guardado
 * es el `customerId`) y customer/charge para cobrarle después. Flow guarda UNA tarjeta por cliente: cada registro
 * crea un cliente nuevo para que cada medio de pago de YoBusco sea independiente.
 */
final class FlowGateway implements RecurringGatewayInterface, BrowserReturnInterface
{
    use ProviderHttp;

    public function __construct(private readonly Payments $config)
    {
    }

    public function name(): string
    {
        return 'flow';
    }

    public function supportsRecurring(): bool
    {
        return true;
    }

    // ------------------------------------------------------------------
    // Inicio del pago
    // ------------------------------------------------------------------

    public function createCheckout(Payment $payment, array $context): array
    {
        if (! empty($context['save_method'])) {
            return $this->startRegistration($payment, $context);
        }

        if ($payment->amount < 1) {
            throw new RuntimeException('Flow no puede cobrar un monto menor a $1.');
        }

        $result = $this->call('POST', 'payment/create', [
            'commerceOrder' => $payment->transaction_id, 'subject' => mb_substr((string) ($context['description'] ?? 'Compra en YoBusco'), 0, 255), 'currency' => 'CLP',
            'amount' => (int) $payment->amount, 'email' => (string) ($context['email'] ?? ''), 'urlConfirmation' => (string) ($context['notify_url'] ?? ''), 'urlReturn' => (string) $context['return_url'],
        ]);

        if (empty($result['body']['url']) || empty($result['body']['token'])) {
            throw new RuntimeException('Flow no devolvió el enlace de pago: ' . $this->errorMessage($result['body'], 'HTTP ' . $result['status']));
        }

        return [
            'redirect_url' => $result['body']['url'] . '?token=' . rawurlencode((string) $result['body']['token']), 'provider_reference' => (string) $result['body']['token'],
            'meta' => ['flow_flow' => 'pay', 'flow_order' => $result['body']['flowOrder'] ?? null],
        ];
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    private function startRegistration(Payment $payment, array $context): array
    {
        $customer = $this->call('POST', 'customer/create', [
            'name' => mb_substr((string) ($context['name'] ?? 'Cliente YoBusco'), 0, 100), 'email' => (string) ($context['email'] ?? ''), 'externalId' => 'yb' . $payment->user_id . '-' . $payment->transaction_id,
        ]);

        if (empty($customer['body']['customerId'])) {
            throw new RuntimeException('Flow no creó el cliente: ' . $this->errorMessage($customer['body'], 'HTTP ' . $customer['status']));
        }

        $customerId = (string) $customer['body']['customerId'];
        $register   = $this->call('POST', 'customer/register', ['customerId' => $customerId, 'url_return' => (string) $context['return_url']]);

        if (empty($register['body']['url']) || empty($register['body']['token'])) {
            throw new RuntimeException('Flow no devolvió el enlace de registro de la tarjeta: ' . $this->errorMessage($register['body'], 'HTTP ' . $register['status']));
        }

        return [
            'redirect_url' => $register['body']['url'] . '?token=' . rawurlencode((string) $register['body']['token']), 'provider_reference' => (string) $register['body']['token'],
            'meta' => ['flow_flow' => 'register', 'flow_customer_id' => $customerId],
        ];
    }

    // ------------------------------------------------------------------
    // Confirmación (webhook) y retorno del navegador
    // ------------------------------------------------------------------

    /**
     * Webhook `urlConfirmation`: Flow envía solo `token`; el estado se consulta a Flow con nuestras credenciales.
     */
    public function parseNotification(array $payload, array $headers = []): array
    {
        $token = trim((string) ($payload['token'] ?? ''));
        if ($token === '') {
            throw new InvalidNotificationException('Notificación de Flow sin token.');
        }

        try {
            $status = $this->paymentStatus($token);
        } catch (RuntimeException $e) {
            throw new InvalidNotificationException('No se pudo consultar el pago a Flow.', 0, $e);
        }

        if (empty($status['commerceOrder'])) {
            throw new InvalidNotificationException('Flow no reconoce ese token.');
        }

        [$state] = $this->map($status);

        return [
            'transaction_id' => (string) $status['commerceOrder'], 'status' => $state, 'provider_reference' => isset($status['flowOrder']) ? (string) $status['flowOrder'] : null,
            'amount' => isset($status['amount']) ? (float) $status['amount'] : null, 'method' => null,
        ];
    }

    public function handleReturn(Payment $payment, array $params): array
    {
        $token = trim((string) ($params['token'] ?? ''));
        if ($token === '') {
            return $this->result('pending');
        }

        // El token del retorno debe ser el que Flow entregó al crear ESTE pago: con el token de otra operación no se
        // puede liquidar (ni anular) un pago ajeno.
        if ($payment->provider_reference !== null && ! hash_equals($payment->provider_reference, $token)) {
            return $this->result('pending');
        }

        return ($payment->metadata['flow_flow'] ?? 'pay') === 'register' ? $this->returnFromRegistration($payment, $token) : $this->returnFromPayment($payment, $token);
    }

    /**
     * @return array<string, mixed>
     */
    private function returnFromPayment(Payment $payment, string $token): array
    {
        $status = $this->paymentStatus($token);

        if (($status['commerceOrder'] ?? null) !== $payment->transaction_id) {
            return $this->result('pending');   // otra operación: se ignora
        }

        [$state, $reason] = $this->map($status);

        return $this->result($state, reference: isset($status['flowOrder']) ? (string) $status['flowOrder'] : null, amount: isset($status['amount']) ? (float) $status['amount'] : null, failure: $reason);
    }

    /**
     * Fin del registro de la tarjeta. Con monto (primer período del plan) se cobra enseguida; sin monto solo se registra.
     *
     * @return array<string, mixed>
     */
    private function returnFromRegistration(Payment $payment, string $token): array
    {
        $result = $this->call('GET', 'customer/getRegisterStatus', ['token' => $token]);
        $body   = $result['body'];

        if ($result['status'] >= 400 || (int) ($body['status'] ?? 0) !== 1 || empty($body['customerId'])) {
            return $this->result('failed', failure: 'Flow no pudo registrar la tarjeta.');
        }

        // El cliente que Flow devuelve debe ser el que creamos para ESTE registro.
        $expected = (string) ($payment->metadata['flow_customer_id'] ?? '');
        if ($expected !== '' && ! hash_equals($expected, (string) $body['customerId'])) {
            return $this->result('pending');
        }

        $customerId = (string) $body['customerId'];
        $method     = ['token' => $customerId, 'brand' => isset($body['creditCardType']) ? (string) $body['creditCardType'] : null, 'last4' => $this->last4($body['last4CardDigits'] ?? null)];

        if ($payment->amount < 1) {
            return $this->result('paid', reference: $token, amount: 0.0, method: $method);
        }

        $charge = $this->charge($customerId, $payment, (string) ($payment->metadata['description'] ?? 'Compra en YoBusco'));
        if ($charge['status'] === 'pending') {
            return $this->result('pending');   // Flow aún no confirma el cobro: no se toca la tarjeta ni se da por fallido
        }

        if ($charge['status'] !== 'paid') {
            $this->removeStoredMethod($customerId, $payment->user_id);   // la tarjeta no se queda registrada si el primer cobro falló

            return $this->result('failed', failure: $charge['failure_reason']);
        }

        return $this->result('paid', reference: $charge['provider_reference'] ?? $token, amount: (float) $payment->amount, method: $method);
    }

    // ------------------------------------------------------------------
    // Cobro recurrente
    // ------------------------------------------------------------------

    public function chargeStoredMethod(string $methodToken, Payment $payment, array $context = []): array
    {
        return $this->charge($methodToken, $payment, (string) ($context['description'] ?? 'Renovación de plan YoBusco'));
    }

    public function lookupCharge(string $transactionId): array
    {
        $result = $this->call('GET', 'payment/getStatusByCommerceId', ['commerceId' => $transactionId]);
        if ($result['status'] >= 400 || empty($result['body']['commerceOrder'])) {
            return ['status' => 'failed', 'provider_reference' => null, 'failure_reason' => 'Flow no registra este cobro.'];
        }

        [$state, $reason] = $this->map($result['body']);

        return ['status' => $state === 'cancelled' ? 'failed' : $state, 'provider_reference' => isset($result['body']['flowOrder']) ? (string) $result['body']['flowOrder'] : null, 'failure_reason' => $reason];
    }

    public function removeStoredMethod(string $methodToken, int $userId): void
    {
        $this->call('POST', 'customer/unRegister', ['customerId' => $methodToken]);
    }

    /**
     * @return array{status: 'paid'|'failed'|'pending', provider_reference: ?string, failure_reason: ?string}
     */
    private function charge(string $customerId, Payment $payment, string $subject): array
    {
        $result = $this->call('POST', 'customer/charge', [
            'customerId' => $customerId, 'amount' => (int) $payment->amount, 'subject' => mb_substr($subject, 0, 255), 'commerceOrder' => $payment->transaction_id, 'currency' => 'CLP',
        ]);

        // 4xx con un cuerpo de error: Flow rechazó el cobro (cliente sin tarjeta, tarjeta inválida…).
        if ($result['status'] >= 400) {
            return ['status' => 'failed', 'provider_reference' => null, 'failure_reason' => $this->errorMessage($result['body'], 'Flow rechazó el cobro.')];
        }

        [$state, $reason] = $this->map($result['body']);

        return [
            'status' => $state === 'cancelled' ? 'failed' : $state, 'provider_reference' => isset($result['body']['flowOrder']) ? (string) $result['body']['flowOrder'] : null,
            'failure_reason' => $reason,
        ];
    }

    // ------------------------------------------------------------------
    // Internos
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function paymentStatus(string $token): array
    {
        $result = $this->call('GET', 'payment/getStatus', ['token' => $token]);
        if ($result['status'] >= 400) {
            throw new RuntimeException('Flow no reconoce el token del pago: ' . $this->errorMessage($result['body'], 'HTTP ' . $result['status']));
        }

        return $result['body'];
    }

    /**
     * Estado de Flow → estado de YoBusco.
     *
     * @param array<string, mixed> $status
     *
     * @return array{0: 'paid'|'failed'|'cancelled'|'pending', 1: ?string}
     */
    private function map(array $status): array
    {
        return match ((int) ($status['status'] ?? 0)) {
            2       => ['paid', null],
            3       => ['failed', 'Flow rechazó el pago.'],
            4       => ['cancelled', 'El pago fue anulado en Flow.'],
            default => ['pending', null],
        };
    }

    /**
     * Llamada firmada. GET lleva los parámetros en la URL; POST, como formulario.
     *
     * @param array<string, scalar> $params
     *
     * @return array{status: int, body: array<string, mixed>, raw: string}
     */
    private function call(string $method, string $service, array $params): array
    {
        $params['apiKey'] = $this->config->flowApiKey;
        $params['s']      = $this->sign($params);

        $url     = $this->baseUrl() . '/' . $service;
        $options = ['headers' => ['Accept' => 'application/json']];

        if ($method === 'GET') {
            $options['query'] = $params;
        } else {
            $options['form_params'] = $params;
        }

        return $this->send('Flow', $method, $url, $options);
    }

    /**
     * Firma de Flow: parámetros ordenados por nombre, concatenados «nombrevalor», HMAC-SHA256 con la clave secreta.
     *
     * @param array<string, scalar> $params sin la clave `s`
     */
    public function sign(array $params): string
    {
        unset($params['s']);
        ksort($params);

        $toSign = '';
        foreach ($params as $name => $value) {
            $toSign .= $name . $value;
        }

        return hash_hmac('sha256', $toSign, $this->config->flowSecretKey);
    }

    private function baseUrl(): string
    {
        $environment = $this->config->flowEnvironment !== '' ? $this->config->flowEnvironment : (ENVIRONMENT === 'production' ? 'production' : 'sandbox');

        return $environment === 'production' ? 'https://www.flow.cl/api' : 'https://sandbox.flow.cl/api';
    }

    /**
     * @param array<string, mixed>|null $method
     *
     * @return array<string, mixed>
     */
    private function result(string $status, ?string $reference = null, ?float $amount = null, ?array $method = null, ?string $failure = null): array
    {
        return ['status' => $status, 'provider_reference' => $reference, 'amount' => $amount, 'method' => $method, 'failure_reason' => $failure];
    }
}
