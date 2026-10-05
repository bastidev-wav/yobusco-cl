<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Entities\Payment;
use Config\Payments;
use RuntimeException;

/**
 * Webpay Plus (Transbank, API REST v1.2) y, si está contratado, Webpay Oneclick para el cobro recurrente.
 *
 * Pago único (Webpay Plus):
 *   1. createCheckout: POST /transactions {buy_order, session_id, amount, return_url} → {token, url}; el cliente va a
 *      `url?token_ws=<token>`.
 *   2. El cliente vuelve a return_url con `token_ws` (pago hecho o rechazado) o con `TBK_TOKEN`, `TBK_ORDEN_COMPRA` y
 *      `TBK_ID_SESION` (abandonó, venció el tiempo o hubo un error del formulario). Webpay NO tiene webhook.
 *   3. handleReturn: PUT /transactions/{token} (commit, una sola vez) y se exige `response_code = 0` y
 *      `status = AUTHORIZED`, que el `buy_order` sea el de este pago y se informa el monto confirmado.
 *
 * Renovación automática (Oneclick Mall): inscripción de la tarjeta (`inscriptions` start/finish → `tbk_user`) y cobro con
 * `transactions` (authorize). Es un contrato aparte con Transbank (otro código de comercio y otra clave).
 *
 * Referencia: https://www.transbankdevelopers.cl/referencia/webpay y /referencia/oneclick
 */
final class WebpayGateway implements RecurringGatewayInterface, BrowserReturnInterface
{
    use ProviderHttp;

    private const PLUS     = '/rswebpaytransaction/api/webpay/v1.2';
    private const ONECLICK = '/rswebpaytransaction/api/oneclick/v1.2';

    public function __construct(private readonly Payments $config)
    {
    }

    public function name(): string
    {
        return 'webpay';
    }

    /** Renovación automática solo con Oneclick contratado y configurado. */
    public function supportsRecurring(): bool
    {
        return $this->config->webpayOneclickCommerceCode !== '' && $this->config->webpayOneclickApiKey !== '' && $this->config->webpayOneclickChildCode !== '';
    }

    // ------------------------------------------------------------------
    // Inicio del pago
    // ------------------------------------------------------------------

    public function createCheckout(Payment $payment, array $context): array
    {
        $this->assertBuyOrder($payment->transaction_id);

        if (! empty($context['save_method'])) {
            return $this->startInscription($payment, $context);
        }

        if ($payment->amount < 1) {
            throw new RuntimeException('Webpay Plus no puede cobrar un monto menor a $1.');
        }

        $result = $this->plus('POST', self::PLUS . '/transactions', [
            'buy_order' => $payment->transaction_id, 'session_id' => 'u' . $payment->user_id, 'amount' => (int) $payment->amount, 'return_url' => (string) $context['return_url'],
        ]);

        if (empty($result['body']['token']) || empty($result['body']['url'])) {
            throw new RuntimeException('Webpay no devolvió el token de la transacción: ' . $this->errorMessage($result['body'], 'HTTP ' . $result['status']));
        }

        $token = (string) $result['body']['token'];

        return [
            'redirect_url' => $result['body']['url'] . '?token_ws=' . rawurlencode($token), 'provider_reference' => $token,
            'meta' => ['webpay_flow' => 'plus'],
        ];
    }

    /**
     * Inscripción Oneclick: el cliente autoriza guardar su tarjeta en el sitio de Transbank. Webpay exige que llegue por
     * POST con TBK_TOKEN, por eso se devuelve un formulario (lo envía automáticamente la página /pagos/ir).
     *
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    private function startInscription(Payment $payment, array $context): array
    {
        if (! $this->supportsRecurring()) {
            throw new GatewayNotConfiguredException('Webpay Oneclick no está configurado: no se puede guardar la tarjeta.');
        }

        $result = $this->oneclick('POST', self::ONECLICK . '/inscriptions', [
            'username' => $this->username($payment->user_id), 'email' => mb_substr((string) ($context['email'] ?? ''), 0, 100), 'response_url' => (string) $context['return_url'],
        ]);

        if (empty($result['body']['token']) || empty($result['body']['url_webpay'])) {
            throw new RuntimeException('Webpay Oneclick no devolvió el token de inscripción: ' . $this->errorMessage($result['body'], 'HTTP ' . $result['status']));
        }

        $token = (string) $result['body']['token'];

        return [
            'redirect_url' => (string) $result['body']['url_webpay'], 'provider_reference' => $token,
            'form' => ['action' => (string) $result['body']['url_webpay'], 'fields' => ['TBK_TOKEN' => $token]],
            'meta' => ['webpay_flow' => 'oneclick'],
        ];
    }

    /** Webpay no envía webhooks: el resultado se confirma cuando el cliente vuelve (handleReturn). */
    public function parseNotification(array $payload, array $headers = []): array
    {
        throw new InvalidNotificationException('Webpay no envía notificaciones: el resultado se confirma al volver el cliente.');
    }

    // ------------------------------------------------------------------
    // Retorno del navegador
    // ------------------------------------------------------------------

    public function handleReturn(Payment $payment, array $params): array
    {
        return ($payment->metadata['webpay_flow'] ?? 'plus') === 'oneclick' ? $this->returnFromInscription($payment, $params) : $this->returnFromPayment($payment, $params);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function returnFromPayment(Payment $payment, array $params): array
    {
        $token = (string) ($params['token_ws'] ?? '');
        $abort = (string) ($params['TBK_TOKEN'] ?? '');

        if ($token === '') {
            // Sin token_ws: el cliente abandonó el formulario o venció el tiempo. No hay nada que confirmar.
            return $this->result('cancelled', failure: $abort === '' ? 'El tiempo para pagar en Webpay venció.' : 'Cancelaste el pago en Webpay.');
        }

        if ($payment->provider_reference !== null && ! hash_equals($payment->provider_reference, $token)) {
            return $this->result('pending');   // el token no es el de este pago: se ignora
        }

        if ($abort !== '') {
            return $this->result('failed', failure: 'Webpay informó un error en el formulario de pago.');
        }

        // Se confirma UNA vez. Si ya se había confirmado (recarga de la página), se consulta el estado.
        $commit = $this->plus('PUT', self::PLUS . '/transactions/' . rawurlencode($token), []);
        if ($commit['status'] >= 400) {
            $commit = $this->plus('GET', self::PLUS . '/transactions/' . rawurlencode($token));
            if ($commit['status'] >= 400) {
                return $this->result('failed', failure: 'No pudimos confirmar el pago con Webpay (el tiempo para confirmarlo venció).');
            }
        }

        $body = $commit['body'];

        if (($body['buy_order'] ?? null) !== $payment->transaction_id) {
            return $this->result('pending');   // otra operación: se ignora
        }

        $approved = (int) ($body['response_code'] ?? -1) === 0 && ($body['status'] ?? '') === 'AUTHORIZED';

        return $this->result(
            $approved ? 'paid' : 'failed', reference: $token, amount: isset($body['amount']) ? (float) $body['amount'] : null,
            failure: $approved ? null : 'Transbank rechazó la transacción (código ' . ($body['response_code'] ?? '?') . ').',
            meta: array_filter(['authorization_code' => $body['authorization_code'] ?? null, 'card_last4' => $this->last4($body['card_detail']['card_number'] ?? null), 'payment_type_code' => $body['payment_type_code'] ?? null]),
        );
    }

    /**
     * Fin de la inscripción Oneclick. Si el pago tiene monto (primer período del plan) se cobra enseguida a la tarjeta
     * recién inscrita; si es solo registrar o cambiar la tarjeta, no se cobra nada.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function returnFromInscription(Payment $payment, array $params): array
    {
        $token = (string) ($params['TBK_TOKEN'] ?? '');
        if ($token === '') {
            return $this->result('cancelled', failure: 'Cancelaste el registro de la tarjeta.');
        }

        if ($payment->provider_reference !== null && ! hash_equals($payment->provider_reference, $token)) {
            return $this->result('pending');
        }

        $finish = $this->oneclick('PUT', self::ONECLICK . '/inscriptions/' . rawurlencode($token), []);
        $body   = $finish['body'];
        if ($finish['status'] >= 400 || (int) ($body['response_code'] ?? -1) !== 0 || empty($body['tbk_user'])) {
            return $this->result('failed', failure: 'Transbank no pudo registrar la tarjeta.');
        }

        $tbkUser = (string) $body['tbk_user'];
        $method  = ['token' => $tbkUser, 'brand' => isset($body['card_type']) ? (string) $body['card_type'] : null, 'last4' => $this->last4($body['card_number'] ?? null)];

        if ($payment->amount < 1) {
            return $this->result('paid', reference: $token, amount: 0.0, method: $method);
        }

        $charge = $this->authorize($tbkUser, $payment);
        if ($charge['status'] !== 'paid') {
            $this->removeStoredMethod($tbkUser, $payment->user_id);   // la tarjeta no se queda inscrita si el primer cobro falló

            return $this->result('failed', failure: $charge['failure_reason']);
        }

        return $this->result('paid', reference: $charge['provider_reference'] ?? $token, amount: (float) $payment->amount, method: $method);
    }

    // ------------------------------------------------------------------
    // Cobro recurrente (Oneclick)
    // ------------------------------------------------------------------

    public function chargeStoredMethod(string $methodToken, Payment $payment, array $context = []): array
    {
        $this->assertBuyOrder($payment->transaction_id);

        return $this->authorize($methodToken, $payment);
    }

    public function lookupCharge(string $transactionId): array
    {
        $result = $this->oneclick('GET', self::ONECLICK . '/transactions/' . rawurlencode($transactionId));
        if ($result['status'] >= 400) {
            return ['status' => 'failed', 'provider_reference' => null, 'failure_reason' => 'Transbank no registra este cobro.'];
        }

        $detail = $result['body']['details'][0] ?? [];
        $state  = (string) ($detail['status'] ?? '');

        return match (true) {
            $state === 'AUTHORIZED' || $state === 'CAPTURED' => ['status' => 'paid', 'provider_reference' => isset($detail['authorization_code']) ? (string) $detail['authorization_code'] : null, 'failure_reason' => null],
            $state === 'INITIALIZED' => ['status' => 'pending', 'provider_reference' => null, 'failure_reason' => null],
            default => ['status' => 'failed', 'provider_reference' => null, 'failure_reason' => 'Transbank rechazó el cobro (' . ($state ?: 'sin estado') . ').'],
        };
    }

    public function removeStoredMethod(string $methodToken, int $userId): void
    {
        $this->oneclick('DELETE', self::ONECLICK . '/inscriptions', ['tbk_user' => $methodToken, 'username' => $this->username($userId)]);
    }

    /**
     * @return array{status: 'paid'|'failed', provider_reference: ?string, failure_reason: ?string}
     */
    private function authorize(string $tbkUser, Payment $payment): array
    {
        $result = $this->oneclick('POST', self::ONECLICK . '/transactions', [
            'username' => $this->username($payment->user_id), 'tbk_user' => $tbkUser, 'buy_order' => $payment->transaction_id,
            'details'  => [['commerce_code' => $this->config->webpayOneclickChildCode, 'buy_order' => $payment->transaction_id, 'amount' => (int) $payment->amount, 'installments_number' => 1]],
        ]);

        if ($result['status'] >= 400) {
            return ['status' => 'failed', 'provider_reference' => null, 'failure_reason' => $this->errorMessage($result['body'], 'Transbank rechazó el cobro.')];
        }

        $detail   = $result['body']['details'][0] ?? [];
        $approved = ($detail['status'] ?? '') === 'AUTHORIZED' && (int) ($detail['response_code'] ?? -1) === 0 && (int) round((float) ($detail['amount'] ?? 0)) === (int) $payment->amount;

        return [
            'status' => $approved ? 'paid' : 'failed', 'provider_reference' => isset($detail['authorization_code']) ? (string) $detail['authorization_code'] : null,
            'failure_reason' => $approved ? null : 'Transbank rechazó el cobro (código ' . ($detail['response_code'] ?? '?') . ').',
        ];
    }

    // ------------------------------------------------------------------
    // Internos
    // ------------------------------------------------------------------

    private function baseUrl(): string
    {
        $environment = $this->config->webpayEnvironment !== '' ? $this->config->webpayEnvironment : (ENVIRONMENT === 'production' ? 'production' : 'integration');

        return $environment === 'production' ? 'https://webpay3g.transbank.cl' : 'https://webpay3gint.transbank.cl';
    }

    /**
     * @param array<string, mixed>|null $json null = sin cuerpo; [] = cuerpo «{}»
     *
     * @return array{status: int, body: array<string, mixed>, raw: string}
     */
    private function plus(string $method, string $path, ?array $json = null): array
    {
        return $this->call($method, $path, $this->config->webpayCommerceCode, $this->config->webpayApiKey, $json);
    }

    /**
     * @param array<string, mixed>|null $json
     *
     * @return array{status: int, body: array<string, mixed>, raw: string}
     */
    private function oneclick(string $method, string $path, ?array $json = null): array
    {
        return $this->call($method, $path, $this->config->webpayOneclickCommerceCode, $this->config->webpayOneclickApiKey, $json);
    }

    /**
     * @param array<string, mixed>|null $json
     *
     * @return array{status: int, body: array<string, mixed>, raw: string}
     */
    private function call(string $method, string $path, string $commerceCode, string $apiKey, ?array $json): array
    {
        $options = ['headers' => ['Tbk-Api-Key-Id' => $commerceCode, 'Tbk-Api-Key-Secret' => $apiKey, 'Content-Type' => 'application/json', 'Accept' => 'application/json']];

        if ($json === []) {
            $options['body'] = '{}';   // json_encode([]) daría «[]»; Transbank espera un objeto
        } elseif ($json !== null) {
            $options['body'] = (string) json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return $this->send('Webpay', $method, $this->baseUrl() . $path, $options);
    }

    /** Identificador estable del cliente ante Transbank (máx. 40 caracteres). */
    private function username(int $userId): string
    {
        return 'yb' . $userId;
    }

    /** Transbank limita el buy_order a 26 caracteres. */
    private function assertBuyOrder(string $transactionId): void
    {
        if (strlen($transactionId) > 26) {
            throw new RuntimeException("El identificador {$transactionId} supera los 26 caracteres que admite Webpay.");
        }
    }

    /**
     * @param array<string, mixed>|null $method
     * @param array<string, mixed>      $meta
     *
     * @return array<string, mixed>
     */
    private function result(string $status, ?string $reference = null, ?float $amount = null, ?array $method = null, ?string $failure = null, array $meta = []): array
    {
        return ['status' => $status, 'provider_reference' => $reference, 'amount' => $amount, 'method' => $method, 'failure_reason' => $failure, 'meta' => $meta];
    }
}
