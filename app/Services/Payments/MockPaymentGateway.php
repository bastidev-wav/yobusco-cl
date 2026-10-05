<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Entities\Payment;

/**
 * Pasarela de PRUEBA (sandbox interno). NO cobra dinero ni contacta a ningún proveedor:
 * redirige a una pantalla local donde se puede simular un pago aprobado o rechazado.
 * Solo está disponible fuera de producción (ver GatewayFactory). Sirve para desarrollar y
 * probar todo el flujo de planes, créditos y promociones sin credenciales reales.
 */
class MockPaymentGateway implements RecurringGatewayInterface
{
    public function __construct(private readonly string $webhookSecret = '')
    {
    }

    public function name(): string
    {
        return 'mock';
    }

    public function createCheckout(Payment $payment, array $context): array
    {
        return [
            'redirect_url'       => site_url('pagos/sandbox/' . $payment->transaction_id),
            'provider_reference' => 'MOCK-' . strtoupper(substr(hash('sha256', $payment->transaction_id), 0, 10)),
        ];
    }

    /**
     * Formato: {transaction_id, status, provider_reference?, amount?} + cabecera
     * `X-YB-Signature` = HMAC-SHA256(cuerpo JSON, webhookSecret) cuando hay secreto configurado.
     */
    public function parseNotification(array $payload, array $headers = []): array
    {
        if ($this->webhookSecret !== '') {
            $signature = $headers['X-YB-Signature'] ?? $headers['x-yb-signature'] ?? '';
            $expected  = hash_hmac('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $this->webhookSecret);

            if (! hash_equals($expected, (string) $signature)) {
                throw new InvalidNotificationException('Firma de webhook inválida.');
            }
        }

        $status = $payload['status'] ?? '';
        if (! in_array($status, ['paid', 'failed', 'cancelled', 'pending'], true) || empty($payload['transaction_id'])) {
            throw new InvalidNotificationException('Notificación incompleta.');
        }

        $method = null;
        if (is_array($payload['method'] ?? null) && ! empty($payload['method']['token'])) {
            $m      = $payload['method'];
            $method = [
                'token' => (string) $m['token'], 'brand' => isset($m['brand']) ? (string) $m['brand'] : null, 'last4' => isset($m['last4']) ? (string) $m['last4'] : null,
                'exp_month' => isset($m['exp_month']) ? (int) $m['exp_month'] : null, 'exp_year' => isset($m['exp_year']) ? (int) $m['exp_year'] : null,
            ];
        }

        return [
            'transaction_id'     => (string) $payload['transaction_id'],
            'status'             => $status,
            'provider_reference' => isset($payload['provider_reference']) ? (string) $payload['provider_reference'] : null,
            'amount'             => isset($payload['amount']) ? (float) $payload['amount'] : null,
            'method'             => $method,
        ];
    }

    public function supportsRecurring(): bool
    {
        return true;
    }

    /**
     * Tarjetas de prueba del sandbox: el token indica cómo responderán los cobros futuros.
     *   mocktok_ok_…       → siempre aprueba
     *   mocktok_decline_…  → siempre rechaza (fondos insuficientes)
     *   mocktok_outage_…   → el proveedor "no responde" (para probar reintentos por falla de comunicación)
     */
    public const CARDS = [
        'ok'      => ['label' => 'Visa 4242 · aprueba los cobros', 'brand' => 'Visa', 'last4' => '4242'],
        'decline' => ['label' => 'Visa 0341 · rechaza los cobros (para probar reintentos)', 'brand' => 'Visa', 'last4' => '0341'],
    ];

    public function chargeStoredMethod(string $methodToken, Payment $payment, array $context = []): array
    {
        if (str_starts_with($methodToken, 'mocktok_outage_')) {
            throw new \RuntimeException('Pasarela de prueba: sin respuesta (simulado).');
        }

        if (str_starts_with($methodToken, 'mocktok_decline_')) {
            return ['status' => 'failed', 'provider_reference' => null, 'failure_reason' => 'Fondos insuficientes (simulado)'];
        }

        if (! str_starts_with($methodToken, 'mocktok_ok_')) {
            return ['status' => 'failed', 'provider_reference' => null, 'failure_reason' => 'Medio de pago desconocido (simulado)'];
        }

        return ['status' => 'paid', 'provider_reference' => 'MOCKCH-' . strtoupper(substr(hash('sha256', $payment->transaction_id), 0, 10)), 'failure_reason' => null];
    }

    public function lookupCharge(string $transactionId): array
    {
        // El sandbox no guarda estado de cobros: lo que quedó "pendiente" se considera no cobrado.
        return ['status' => 'failed', 'provider_reference' => null, 'failure_reason' => 'Cobro no confirmado (simulado)'];
    }

    public function removeStoredMethod(string $methodToken, int $userId): void
    {
        // Nada que borrar: el sandbox no guarda nada.
    }

    /** Token de prueba para una de las tarjetas de CARDS. */
    public static function tokenFor(string $card): string
    {
        return 'mocktok_' . (isset(self::CARDS[$card]) ? $card : 'ok') . '_' . bin2hex(random_bytes(6));
    }
}