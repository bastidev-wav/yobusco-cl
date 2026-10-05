<?php

declare(strict_types=1);

namespace App\Services\Payments;

use Config\Payments;

/**
 * Fábrica de pasarelas según `payments.driver`.
 *
 * Para integrar un proveedor real: cree una clase que implemente PaymentGatewayInterface
 * (p. ej. WebpayGateway), colóquela en `app/Services/Payments/`, agréguela al `match` de
 * abajo y complete las credenciales en `.env` (ver docs/PAGOS.md). Nada de esto está
 * simulado: si el driver elegido no está implementado se lanza una excepción explícita.
 */
class GatewayFactory
{
    public function __construct(private readonly ?Payments $config = null)
    {
    }

    public function make(?string $driver = null): PaymentGatewayInterface
    {
        $config = $this->config ?? config(Payments::class);
        $driver ??= $config->driver;

        return match ($driver) {
            'mock' => $this->mock($config),
            'webpay', 'flow', 'mercadopago' => throw new GatewayNotConfiguredException(
                "El proveedor «{$driver}» tiene configuración preparada pero su adaptador aún no está implementado. "
                . 'Implementa PaymentGatewayInterface y regístralo en GatewayFactory (ver docs/PAGOS.md).',
            ),
            default => throw new GatewayNotConfiguredException("Driver de pagos desconocido: {$driver}"),
        };
    }

    /** ¿Hay una pasarela utilizable ahora mismo? (para habilitar/ocultar botones de compra). */
    public function isAvailable(): bool
    {
        try {
            $this->make();

            return true;
        } catch (GatewayNotConfiguredException) {
            return false;
        }
    }

    private function mock(Payments $config): MockPaymentGateway
    {
        if (ENVIRONMENT === 'production') {
            throw new GatewayNotConfiguredException(
                'La pasarela de prueba (mock) está deshabilitada en producción. Configura un proveedor real en payments.driver.',
            );
        }

        return new MockPaymentGateway($config->webhookSecret);
    }
}
