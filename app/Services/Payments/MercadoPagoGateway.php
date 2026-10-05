<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Entities\Payment;
use Config\Payments;
use RuntimeException;

/**
 * Mercado Pago (Checkout Pro, API REST con access token).
 *
 *   1. createCheckout: POST /checkout/preferences con el monto, `external_reference` = nuestro id de transacción,
 *      `back_urls` y `notification_url` → {id, init_point}; el cliente va a `init_point`.
 *   2. Webhook: Mercado Pago avisa `{type: payment, data: {id}}` (y `?data.id=` en la URL). Se valida la cabecera
 *      `x-signature` (HMAC-SHA256, si hay clave de webhook configurada) y se CONSULTA el pago con nuestro token:
 *      GET /v1/payments/{id} → status, external_reference, transaction_amount.
 *   3. Retorno del navegador (`payment_id`, `status`, `external_reference` en la URL): jamás se confía en esos
 *      parámetros; se consulta el pago igual y se exige que su `external_reference` sea el de este pago.
 *
 * Renovación automática: NO está soportada. Guardar una tarjeta en Mercado Pago exige tokenizarla en el navegador con su
 * SDK (MercadoPago.js) y el modelo alternativo (suscripciones/preapproval) cobra el propio proveedor, no nosotros.
 * Por eso `supportsRecurring()` es false y este proveedor no ofrece «Renovar automáticamente».
 *
 * Referencia: https://www.mercadopago.cl/developers
 */
final class MercadoPagoGateway implements PaymentGatewayInterface, BrowserReturnInterface
{
    use ProviderHttp;

    private const BASE = 'https://api.mercadopago.com';

    public function __construct(private readonly Payments $config)
    {
    }

    public function name(): string
    {
        return 'mercadopago';
    }

    public function supportsRecurring(): bool
    {
        return false;
    }

    // ------------------------------------------------------------------
    // Inicio del pago
    // ------------------------------------------------------------------

    public function createCheckout(Payment $payment, array $context): array
    {
        if ($payment->amount < 1) {
            throw new RuntimeException('Mercado Pago no puede cobrar un monto menor a $1.');
        }

        $returnUrl = (string) $context['return_url'];
        $body      = [
            'items' => [[
                'id' => $payment->transaction_id, 'title' => mb_substr((string) ($context['description'] ?? 'Compra en YoBusco'), 0, 250), 'quantity' => 1,
                'unit_price' => (int) $payment->amount, 'currency_id' => 'CLP',
            ]],
            'external_reference' => $payment->transaction_id,
            'back_urls' => ['success' => $returnUrl, 'failure' => $returnUrl, 'pending' => $returnUrl],
            'statement_descriptor' => 'YOBUSCO',
        ];

        if (! empty($context['email'])) {
            $body['payer'] = ['email' => (string) $context['email']];
        }

        // Mercado Pago solo acepta direcciones públicas con HTTPS para volver solo y para avisar por webhook.
        if (str_starts_with($returnUrl, 'https://')) {
            $body['auto_return'] = 'approved';
        }
        if (! empty($context['notify_url']) && str_starts_with((string) $context['notify_url'], 'https://')) {
            $body['notification_url'] = (string) $context['notify_url'];
        }

        $result = $this->call('POST', '/checkout/preferences', ['json' => $body]);

        $url = str_starts_with($this->config->mercadopagoAccessToken, 'TEST-')
            ? ($result['body']['sandbox_init_point'] ?? $result['body']['init_point'] ?? null)
            : ($result['body']['init_point'] ?? null);

        if (empty($result['body']['id']) || empty($url)) {
            throw new RuntimeException('Mercado Pago no devolvió el enlace de pago: ' . $this->errorMessage($result['body'], 'HTTP ' . $result['status']));
        }

        return ['redirect_url' => (string) $url, 'provider_reference' => (string) $result['body']['id']];
    }

    // ------------------------------------------------------------------
    // Webhook
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $payload cuerpo JSON + clave `query` con los parámetros de la URL
     */
    public function parseNotification(array $payload, array $headers = []): array
    {
        $query = is_array($payload['query'] ?? null) ? $payload['query'] : [];
        $type  = (string) ($payload['type'] ?? $payload['topic'] ?? $query['type'] ?? $query['topic'] ?? '');

        if ($type !== 'payment') {
            throw new IgnoredNotificationException("Aviso de tipo «{$type}» sin acción.");
        }

        $dataId = (string) ($query['data.id'] ?? $payload['data']['id'] ?? $query['id'] ?? $payload['id'] ?? '');
        if ($dataId === '' || preg_match('/^\d{1,20}$/', $dataId) !== 1) {
            throw new InvalidNotificationException('Notificación de Mercado Pago sin un identificador de pago válido.');
        }

        $this->verifySignature($dataId, $headers, $query);

        try {
            $payment = $this->fetchPayment($dataId);
        } catch (RuntimeException $e) {
            throw new InvalidNotificationException('No se pudo consultar el pago a Mercado Pago.', 0, $e);
        }

        if (empty($payment['external_reference'])) {
            throw new InvalidNotificationException('El pago de Mercado Pago no tiene referencia externa.');
        }

        [$state] = $this->map($payment);

        return [
            'transaction_id' => (string) $payment['external_reference'], 'status' => $state, 'provider_reference' => (string) $payment['id'],
            'amount' => $this->amountOf($payment), 'method' => null,
        ];
    }

    /**
     * Firma del webhook: cabecera `x-signature: ts=<marca>,v1=<hash>` con hash = HMAC-SHA256 de
     * `id:<data.id>;request-id:<x-request-id>;ts:<marca>;` usando la clave secreta del webhook. Si no hay clave
     * configurada no se valida (la consulta autenticada del pago sigue siendo la fuente de verdad).
     *
     * @param array<string, string> $headers
     * @param array<string, mixed>  $query
     */
    private function verifySignature(string $dataId, array $headers, array $query): void
    {
        $secret = $this->config->mercadopagoWebhookSecret;
        if ($secret === '') {
            return;
        }

        $headers  = array_change_key_case($headers, CASE_LOWER);
        $received = (string) ($headers['x-signature'] ?? '');
        $ts       = null;
        $hash     = null;
        foreach (explode(',', $received) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 'ts') {
                $ts = $value;
            } elseif ($key === 'v1') {
                $hash = $value;
            }
        }

        if ($ts === null || $hash === null || $ts === '' || $hash === '') {
            throw new InvalidNotificationException('Falta la firma del webhook de Mercado Pago.');
        }

        // Si el identificador es alfanumérico se firma en minúsculas (los de pagos son numéricos).
        $id       = isset($query['data.id']) ? strtolower($dataId) : $dataId;
        $manifest = 'id:' . $id . ';';
        if (($headers['x-request-id'] ?? '') !== '') {
            $manifest .= 'request-id:' . $headers['x-request-id'] . ';';
        }
        $manifest .= 'ts:' . $ts . ';';

        if (! hash_equals(hash_hmac('sha256', $manifest, $secret), strtolower($hash))) {
            throw new InvalidNotificationException('Firma de webhook de Mercado Pago inválida.');
        }
    }

    // ------------------------------------------------------------------
    // Retorno del navegador
    // ------------------------------------------------------------------

    public function handleReturn(Payment $payment, array $params): array
    {
        $paymentId = (string) ($params['payment_id'] ?? $params['collection_id'] ?? '');
        $found     = null;

        if (preg_match('/^\d{1,20}$/', $paymentId) === 1) {
            $found = $this->fetchPayment($paymentId);
        } else {
            // Sin payment_id (abandonó antes de pagar): se busca por nuestra referencia, por si ya hay un pago.
            $found = $this->findByReference($payment->transaction_id);
        }

        if ($found === null) {
            return $this->result('pending');
        }

        // Un pago de OTRA operación (parámetro manipulado) no puede liquidar este.
        if (($found['external_reference'] ?? null) !== $payment->transaction_id) {
            return $this->result('pending');
        }

        [$state, $reason] = $this->map($found);

        return $this->result($state, reference: (string) $found['id'], amount: $this->amountOf($found), failure: $reason);
    }

    // ------------------------------------------------------------------
    // Internos
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function fetchPayment(string $id): array
    {
        $result = $this->call('GET', '/v1/payments/' . rawurlencode($id));
        if ($result['status'] >= 400 || empty($result['body']['id'])) {
            throw new RuntimeException('Mercado Pago no devolvió el pago: ' . $this->errorMessage($result['body'], 'HTTP ' . $result['status']));
        }

        return $result['body'];
    }

    /**
     * El pago más relevante de una referencia: uno aprobado si existe; si no, el más reciente.
     *
     * @return array<string, mixed>|null
     */
    private function findByReference(string $reference): ?array
    {
        $result = $this->call('GET', '/v1/payments/search', ['query' => ['external_reference' => $reference, 'sort' => 'date_created', 'criteria' => 'desc', 'limit' => 5]]);
        if ($result['status'] >= 400) {
            throw new RuntimeException('Mercado Pago no pudo buscar el pago: ' . $this->errorMessage($result['body'], 'HTTP ' . $result['status']));
        }

        $results = array_values(array_filter((array) ($result['body']['results'] ?? []), 'is_array'));
        foreach ($results as $candidate) {
            if (($candidate['status'] ?? '') === 'approved') {
                return $candidate;
            }
        }

        return $results[0] ?? null;
    }

    /**
     * @param array<string, mixed> $payment
     *
     * @return array{0: 'paid'|'failed'|'cancelled'|'pending', 1: ?string}
     */
    private function map(array $payment): array
    {
        if (($payment['currency_id'] ?? 'CLP') !== 'CLP') {
            return ['failed', 'El pago no fue en pesos chilenos.'];
        }

        return match ((string) ($payment['status'] ?? '')) {
            'approved'                                    => ['paid', null],
            'rejected'                                    => ['failed', 'Mercado Pago rechazó el pago' . (! empty($payment['status_detail']) ? ' (' . $payment['status_detail'] . ')' : '') . '.'],
            'cancelled'                                   => ['cancelled', 'El pago fue cancelado en Mercado Pago.'],
            'refunded', 'charged_back'                    => ['failed', 'El pago fue devuelto en Mercado Pago.'],
            default                                       => ['pending', null],   // pending, in_process, authorized, in_mediation
        };
    }

    /** @param array<string, mixed> $payment */
    private function amountOf(array $payment): ?float
    {
        return isset($payment['transaction_amount']) ? (float) $payment['transaction_amount'] : null;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array{status: int, body: array<string, mixed>, raw: string}
     */
    private function call(string $method, string $path, array $options = []): array
    {
        $options['headers'] = ['Authorization' => 'Bearer ' . $this->config->mercadopagoAccessToken, 'Accept' => 'application/json'] + ($options['headers'] ?? []);

        return $this->send('Mercado Pago', $method, self::BASE . $path, $options);
    }

    /**
     * @return array<string, mixed>
     */
    private function result(string $status, ?string $reference = null, ?float $amount = null, ?string $failure = null): array
    {
        return ['status' => $status, 'provider_reference' => $reference, 'amount' => $amount, 'method' => null, 'failure_reason' => $failure];
    }
}
