<?php

declare(strict_types=1);

namespace App\Services\Payments;

use RuntimeException;
use Throwable;

/**
 * Llamadas HTTP comunes a los proveedores de pago.
 *
 * Distingue dos tipos de falla, porque el sistema reacciona distinto:
 *  - el proveedor RESPONDIÓ con un error de negocio (4xx: tarjeta rechazada, token vencido…): se devuelve el estado y el
 *    cuerpo para que el adaptador lo interprete (un rechazo no es una excepción);
 *  - no se pudo hablar con el proveedor o este falló (red, tiempo agotado, 5xx): se lanza RuntimeException. Con una
 *    falla así el cobro pudo haberse hecho igual, por eso el llamador NUNCA lo da por fallido sin conciliar.
 */
trait ProviderHttp
{
    /**
     * @param array<string, mixed> $options headers, json, form_params, query, body
     *
     * @return array{status: int, body: array<string, mixed>, raw: string}
     */
    private function send(string $provider, string $method, string $url, array $options = [], int $timeout = 20): array
    {
        $client = service('curlrequest', ['timeout' => $timeout, 'connect_timeout' => 8, 'http_errors' => false, 'allow_redirects' => false]);

        try {
            $response = $client->request($method, $url, $options);
        } catch (Throwable $e) {
            throw new RuntimeException("{$provider}: no se pudo contactar al proveedor ({$e->getMessage()}).", 0, $e);
        }

        $status = (int) $response->getStatusCode();
        $raw    = (string) $response->getBody();

        if ($status >= 500) {
            throw new RuntimeException("{$provider}: el proveedor respondió HTTP {$status}.");
        }

        $body = json_decode($raw, true);

        return ['status' => $status, 'body' => is_array($body) ? $body : [], 'raw' => $raw];
    }

    /**
     * Extrae un mensaje de error legible (sin datos sensibles) de la respuesta de un proveedor.
     *
     * @param array<string, mixed> $body
     */
    private function errorMessage(array $body, string $fallback): string
    {
        foreach (['error_message', 'message', 'error', 'cause'] as $key) {
            if (isset($body[$key]) && is_string($body[$key]) && $body[$key] !== '') {
                return mb_substr($body[$key], 0, 200);
            }
        }

        return $fallback;
    }

    /** Últimos 4 dígitos de un número de tarjeta enmascarado, o null. */
    private function last4(mixed $cardNumber): ?string
    {
        return preg_match('/(\d{4})\D*$/', (string) $cardNumber, $m) === 1 ? $m[1] : null;
    }
}
