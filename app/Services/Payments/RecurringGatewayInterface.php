<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Entities\Payment;

/**
 * Pasarela con cobro recurrente: puede GUARDAR un medio de pago (el cliente lo autoriza una vez, en el sitio del
 * proveedor) y COBRARLE después sin que el cliente esté presente (renovación automática de planes).
 *
 * Qué implementa cada proveedor real (ver docs/PAGOS.md):
 *  - Webpay Plus Oneclick: inscripción (start/finish) → tokens de tarjeta; cobro con "authorize".
 *  - Flow: registro de cliente/tarjeta → cobro con "customer/charge" (o suscripciones propias de Flow).
 *  - Mercado Pago: tarjeta guardada (customers/cards) + pago con card_id, o preapproval.
 *
 * El flujo de guardado ocurre dentro de createCheckout() (contexto `save_method = true`) y el medio guardado vuelve en
 * la notificación (clave `method` de parseNotification): `{token, brand, last4, exp_month, exp_year}`.
 * Nunca se manejan ni se almacenan datos de tarjeta: solo el token que el proveedor entrega.
 */
interface RecurringGatewayInterface extends PaymentGatewayInterface
{
    /**
     * Cobra a un medio de pago guardado. Un rechazo (sin fondos, tarjeta vencida…) NO lanza excepción: se informa en
     * `status = failed`. Solo se lanza ante un fallo de comunicación o de configuración (para reintentar más tarde).
     *
     * @param array<string, mixed> $context description, email, reference
     *
     * @return array{status: 'paid'|'failed', provider_reference: ?string, failure_reason: ?string}
     *
     * @throws \RuntimeException si no se pudo hablar con el proveedor
     */
    public function chargeStoredMethod(string $methodToken, Payment $payment, array $context = []): array;

    /**
     * Estado de un cobro ya enviado (para conciliar si el proceso se cayó antes de registrar el resultado).
     *
     * @return array{status: 'paid'|'failed'|'pending', provider_reference: ?string, failure_reason: ?string}
     */
    public function lookupCharge(string $transactionId): array;

    /** Elimina el medio de pago guardado en el proveedor (el cliente lo quitó o cerró su cuenta). */
    public function removeStoredMethod(string $methodToken): void;
}
