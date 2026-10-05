<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Configuración de pasarelas de pago.
 *
 * - `driver = mock` usa la pasarela de PRUEBA interna (no cobra nada; solo desarrollo/QA).
 * - Para producción debe implementarse un adaptador de PaymentGatewayInterface para el
 *   proveedor elegido (Webpay Plus, Flow, Mercado Pago, etc.) y registrarse en
 *   App\Services\Payments\GatewayFactory. Las credenciales se colocan SOLO en `.env`.
 * - Nunca se almacenan datos de tarjetas.
 */
class Payments extends BaseConfig
{
    /** mock | webpay | flow | mercadopago */
    public string $driver = 'mock';

    /** Secreto para firmar/verificar webhooks (HMAC-SHA256). */
    public string $webhookSecret = '';

    // Credenciales de proveedores (se completan en .env; vacío = no configurado)
    public string $webpayCommerceCode = '';
    public string $webpayApiKey = '';
    public string $flowApiKey = '';
    public string $flowSecretKey = '';
    public string $mercadopagoAccessToken = '';

    /** Proveedores soportados por la arquitectura (la implementación puede estar pendiente). */
    public array $providers = [
        'mock'        => ['label' => 'Pasarela de prueba (sandbox interno)', 'implemented' => true],
        'webpay'      => ['label' => 'Webpay Plus (Transbank)',              'implemented' => false],
        'flow'        => ['label' => 'Flow',                                 'implemented' => false],
        'mercadopago' => ['label' => 'Mercado Pago',                         'implemented' => false],
    ];

    /** IVA aplicado a planes (informativo en el resumen de compra). */
    public float $vatRate = 0.19;

    /**
     * Renovación automática: días tras el vencimiento en que se reintenta un cobro rechazado (el primer intento se
     * hace al vencer). Agotados los reintentos se desactiva la renovación automática.
     *
     * @var list<int>
     */
    public array $renewalRetryDays = [3, 7];
}
