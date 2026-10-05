<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Entities\Payment;

/**
 * Contrato de una pasarela de pago. YoBusco no asume un único proveedor: cada
 * adaptador (Webpay Plus, Flow, Mercado Pago, etc.) implementa esta interfaz y se
 * registra en GatewayFactory. Nunca se manejan ni almacenan datos de tarjetas: el
 * usuario paga en el sitio del proveedor y solo recibimos el resultado.
 */
interface PaymentGatewayInterface
{
    /** Identificador del proveedor guardado en `payments.provider`. */
    public function name(): string;

    /**
     * Crea la transacción en el proveedor y devuelve a dónde redirigir al usuario.
     *
     * @param array<string, mixed> $context description, return_url, cancel_url, email
     *
     * @return array{redirect_url: string, provider_reference: string}
     */
    public function createCheckout(Payment $payment, array $context): array;

    /**
     * Valida (firma/consulta al proveedor) y normaliza una notificación o retorno.
     *
     * @param array<string, mixed>  $payload
     * @param array<string, string> $headers
     *
     * @return array{transaction_id: string, status: string, provider_reference: ?string, amount: ?float}
     *                                                                                                       status: paid | failed | cancelled | pending
     *
     * @throws InvalidNotificationException si la firma o los datos no son válidos
     */
    public function parseNotification(array $payload, array $headers = []): array;

    /** ¿El proveedor soporta cobros recurrentes/suscripciones nativas? */
    public function supportsRecurring(): bool;
}
