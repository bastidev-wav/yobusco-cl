<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Configuración de pasarelas de pago.
 *
 * - `driver` es la LISTA (separada por comas) de proveedores habilitados. Cada uno solo se ofrece al cliente si además
 *   tiene sus credenciales en `.env`: el botón de un proveedor sin credenciales no aparece. Por defecto están las tres.
 * - `mock` es la pasarela de PRUEBA interna (no cobra nada): solo funciona fuera de producción y solo si se agrega a la
 *   lista (`payments.driver = mock` o `webpay,flow,mercadopago,mock`).
 * - Las credenciales se colocan SOLO en `.env`. Nunca se almacenan datos de tarjetas.
 * - Guía por proveedor: docs/PAGOS.md.
 */
class Payments extends BaseConfig
{
    /** Proveedores habilitados, en el orden en que se ofrecen: webpay | flow | mercadopago | mock (solo desarrollo). */
    public string $driver = 'webpay,flow,mercadopago';

    /** Secreto para firmar/verificar webhooks de la pasarela de prueba (HMAC-SHA256). */
    public string $webhookSecret = '';

    // ---- Webpay Plus (Transbank) -------------------------------------------------------------------------------
    public string $webpayCommerceCode = '';
    public string $webpayApiKey       = '';
    /** integration | production. Vacío = production si CI_ENVIRONMENT es production, integration en el resto. */
    public string $webpayEnvironment = '';

    /**
     * Webpay Oneclick (cobro recurrente): contrato aparte con Transbank, con su propio código de comercio (mall), su
     * clave y el código de la tienda hija. Sin estos tres, Webpay no ofrece renovación automática.
     */
    public string $webpayOneclickCommerceCode = '';
    public string $webpayOneclickApiKey       = '';
    public string $webpayOneclickChildCode    = '';

    // ---- Flow -----------------------------------------------------------------------------------------------------
    public string $flowApiKey    = '';
    public string $flowSecretKey = '';
    /** sandbox | production. Vacío = production si CI_ENVIRONMENT es production, sandbox en el resto. */
    public string $flowEnvironment = '';

    // ---- Mercado Pago -----------------------------------------------------------------------------------------------
    public string $mercadopagoAccessToken = '';
    /** Clave secreta de los webhooks (panel de desarrolladores > Webhooks). Si se define, se exige la firma. */
    public string $mercadopagoWebhookSecret = '';

    /** Proveedores soportados y cómo se muestran al cliente. */
    public array $providers = [
        'webpay'      => ['label' => 'Webpay (Transbank)', 'hint' => 'Tarjetas de crédito y débito',                'implemented' => true],
        'flow'        => ['label' => 'Flow',               'hint' => 'Tarjetas, transferencia y otros medios',      'implemented' => true],
        'mercadopago' => ['label' => 'Mercado Pago',       'hint' => 'Tarjetas, saldo en Mercado Pago y más',       'implemented' => true],
        'mock'        => ['label' => 'Pasarela de prueba', 'hint' => 'Sandbox interno: no se cobra dinero real',    'implemented' => true],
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
