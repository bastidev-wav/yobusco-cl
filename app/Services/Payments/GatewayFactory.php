<?php

declare(strict_types=1);

namespace App\Services\Payments;

use Config\Payments;

/**
 * Fábrica de pasarelas.
 *
 * `payments.driver` es la lista (separada por comas) de proveedores HABILITADOS. Un proveedor solo está DISPONIBLE (se
 * ofrece al cliente) si además tiene sus credenciales en `.env`: así se pueden dejar los tres habilitados y cada botón
 * aparece solo cuando se configura. El `mock` (sandbox) nunca está disponible en producción.
 *
 *   enabled()   lo que dice `payments.driver`
 *   available() habilitados + con credenciales  → lo que ve el cliente
 *   make($x)    el adaptador de un proveedor con credenciales (también para operaciones sobre pagos que ya existen,
 *               como un webhook o un cobro recurrente, aunque ya no se ofrezca para compras nuevas)
 *
 * Para agregar un proveedor: implementar PaymentGatewayInterface (y BrowserReturnInterface / RecurringGatewayInterface
 * si corresponde), sumarlo a `Config\Payments::$providers` y a `isConfigured()` / `build()` de aquí (ver docs/PAGOS.md).
 */
class GatewayFactory
{
    public function __construct(private readonly ?Payments $config = null)
    {
    }

    /** @return list<string> proveedores habilitados, en el orden en que se ofrecen */
    public function enabled(): array
    {
        $known = array_keys($this->config()->providers);
        $list  = array_filter(array_map(static fn (string $p): string => strtolower(trim($p)), explode(',', $this->config()->driver)));

        return array_values(array_unique(array_filter($list, static fn (string $p): bool => in_array($p, $known, true))));
    }

    /** @return list<string> proveedores habilitados que además tienen credenciales (y el sandbox solo fuera de producción) */
    public function available(): array
    {
        return array_values(array_filter($this->enabled(), fn (string $p): bool => $this->isConfigured($p)));
    }

    public function isAvailable(): bool
    {
        return $this->available() !== [];
    }

    public function isConfigured(string $provider): bool
    {
        $c = $this->config();

        return match ($provider) {
            'mock'        => ENVIRONMENT !== 'production',
            'webpay'      => $c->webpayCommerceCode !== '' && $c->webpayApiKey !== '',
            'flow'        => $c->flowApiKey !== '' && $c->flowSecretKey !== '',
            'mercadopago' => $c->mercadopagoAccessToken !== '',
            default       => false,
        };
    }

    public function label(string $provider): string
    {
        return (string) ($this->config()->providers[$provider]['label'] ?? $provider);
    }

    /**
     * @param string|null $driver null = el primer proveedor disponible
     *
     * @throws GatewayNotConfiguredException
     */
    public function make(?string $driver = null): PaymentGatewayInterface
    {
        $driver = $driver !== null ? strtolower($driver) : ($this->available()[0] ?? null);

        if ($driver === null) {
            throw new GatewayNotConfiguredException('No hay una pasarela de pago configurada. Agrega las credenciales de un proveedor en .env (ver docs/PAGOS.md).');
        }

        if (! isset($this->config()->providers[$driver])) {
            throw new GatewayNotConfiguredException("Proveedor de pagos desconocido: {$driver}");
        }

        if ($driver === 'mock' && ENVIRONMENT === 'production') {
            throw new GatewayNotConfiguredException('La pasarela de prueba (mock) está deshabilitada en producción. Configura un proveedor real en payments.driver.');
        }

        if (! $this->isConfigured($driver)) {
            throw new GatewayNotConfiguredException("El proveedor «{$driver}» no tiene sus credenciales configuradas en .env (ver docs/PAGOS.md).");
        }

        return $this->build($driver);
    }

    private function build(string $driver): PaymentGatewayInterface
    {
        $config = $this->config();

        return match ($driver) {
            'mock'        => new MockPaymentGateway($config->webhookSecret),
            'webpay'      => new WebpayGateway($config),
            'flow'        => new FlowGateway($config),
            'mercadopago' => new MercadoPagoGateway($config),
        };
    }

    public function config(): Payments
    {
        return $this->config ?? config(Payments::class);
    }
}
