<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Entities\Payment;

/**
 * Pasarela que informa el resultado cuando el cliente VUELVE al sitio (Webpay devuelve un token que hay que confirmar,
 * Flow y Mercado Pago devuelven una referencia que hay que consultar).
 *
 * Reglas para quien implemente esto:
 *  - Los parámetros del retorno vienen del NAVEGADOR: nunca se confía en ellos. Todo se confirma o se consulta al
 *    proveedor con las credenciales del comercio y se verifica que la operación corresponda a ESTE pago
 *    (orden de compra / referencia externa) y a su monto.
 *  - Volver a abrir la URL (recargar, botón atrás) no debe romper nada: la liquidación posterior es idempotente.
 *  - Un fallo de comunicación se informa con una excepción (el pago sigue pendiente y se puede reintentar); un rechazo
 *    del proveedor NO es una excepción: se devuelve `status = failed`.
 */
interface BrowserReturnInterface
{
    /**
     * @param array<string, mixed> $params parámetros que llegaron en el retorno (GET + POST)
     *
     * @return array{status: 'paid'|'failed'|'cancelled'|'pending', provider_reference: ?string, amount: ?float, method: ?array<string, mixed>, failure_reason: ?string}
     *
     * @throws \RuntimeException si no se pudo hablar con el proveedor
     */
    public function handleReturn(Payment $payment, array $params): array;
}
