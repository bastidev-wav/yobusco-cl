<?php

declare(strict_types=1);

namespace App\Controllers\Concerns;

/**
 * Elegir con qué pasarela se paga. Solo se ofrecen las que están habilitadas Y tienen sus credenciales en `.env`:
 *   - ninguna       → error claro (los botones de compra ya aparecen deshabilitados);
 *   - una sola      → se usa sin preguntar;
 *   - varias        → se muestra la pantalla «¿Cómo quieres pagar?» con un botón por proveedor.
 *
 * Quien lo usa recibe `provider` (código elegido), `error` (mensaje) o `view` (pantalla ya renderizada para devolver).
 */
trait ChoosesPaymentProvider
{
    /**
     * @param bool                  $recurring solo proveedores que permiten renovación automática
     * @param array<string, mixed>  $context   title, summary, action (URL del formulario), hidden (campos a repetir), backUrl
     *
     * @return array{provider?: string, error?: string, view?: string}
     */
    protected function pickProvider(bool $recurring, array $context): array
    {
        $payments = service('payments');
        $options  = $payments->providers($recurring);
        $chosen   = (string) $this->request->getPost('provider');

        if ($chosen !== '') {
            foreach ($options as $option) {
                if ($option['code'] === $chosen) {
                    return ['provider' => $chosen];
                }
            }

            return ['error' => 'Ese medio de pago no está disponible.'];
        }

        if ($options === []) {
            return ['error' => $recurring && $payments->providers() !== []
                ? 'La renovación automática no está disponible con las pasarelas de pago actuales.'
                : 'Los pagos no están disponibles en este momento.'];
        }

        if (count($options) === 1) {
            return ['provider' => $options[0]['code']];
        }

        return ['view' => view('payments/choose', $context + ['options' => $options, 'recurring' => $recurring])];
    }
}
