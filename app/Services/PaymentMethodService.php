<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PaymentMethodModel;
use App\Services\Payments\RecurringGatewayInterface;
use Throwable;

/**
 * Medios de pago guardados para la renovación automática.
 *
 * Solo se guarda el TOKEN que entrega el proveedor (cifrado), la marca y los últimos 4 dígitos. Nunca el número de
 * tarjeta, el CVV ni nada con lo que se pueda cobrar fuera de este comercio.
 */
class PaymentMethodService
{
    /**
     * Guarda (o reutiliza) un medio de pago del cliente.
     *
     * @param array{token: string, brand?: ?string, last4?: ?string, exp_month?: ?int, exp_year?: ?int} $method
     */
    public function store(int $userId, string $provider, array $method): int
    {
        $model = model(PaymentMethodModel::class);
        $hash  = hash('sha256', $provider . '|' . $method['token']);

        $existing = $model->withDeleted()->where(['user_id' => $userId, 'token_hash' => $hash])->first();
        if ($existing !== null) {
            if ($existing['deleted_at'] !== null) {   // lo había quitado y lo vuelve a agregar
                db_connect()->table('payment_methods')->where('id', $existing['id'])->update(['deleted_at' => null, 'updated_at' => now_db()]);
            }

            return (int) $existing['id'];
        }

        $id = $model->insert([
            'user_id' => $userId, 'provider' => $provider, 'token_hash' => $hash,
            'token_encrypted' => base64_encode(service('encrypter')->encrypt($method['token'])),
            'brand' => isset($method['brand']) ? mb_substr((string) $method['brand'], 0, 30) : null,
            'last4' => isset($method['last4']) && preg_match('/^\d{4}$/', (string) $method['last4']) === 1 ? (string) $method['last4'] : null,
            'exp_month' => $method['exp_month'] ?? null, 'exp_year' => $method['exp_year'] ?? null,
        ], true);

        service('audit')->log('payment_method_saved', 'payment_method', (int) $id, [], ['provider' => $provider, 'last4' => $method['last4'] ?? null], [], $userId);

        return (int) $id;
    }

    /**
     * Medios del cliente SIN el token (para mostrar en pantalla).
     *
     * @return list<array<string, mixed>>
     */
    public function forUser(int $userId): array
    {
        return model(PaymentMethodModel::class)->select('id, provider, brand, last4, exp_month, exp_year, created_at')->where('user_id', $userId)->orderBy('id', 'DESC')->findAll();
    }

    /** @return array<string, mixed>|null fila sin el token */
    public function find(int $methodId, ?int $userId = null): ?array
    {
        $builder = model(PaymentMethodModel::class)->select('id, user_id, provider, brand, last4, exp_month, exp_year')->where('id', $methodId);
        if ($userId !== null) {
            $builder->where('user_id', $userId);
        }

        return $builder->first();
    }

    /** Token descifrado: solo lo usa el cobro recurrente. */
    public function token(int $methodId): ?string
    {
        $row = model(PaymentMethodModel::class)->select('token_encrypted')->find($methodId);
        if ($row === null) {
            return null;
        }

        try {
            $raw = base64_decode((string) $row['token_encrypted'], true);

            return $raw === false ? null : service('encrypter')->decrypt($raw);
        } catch (Throwable $e) {
            log_message('error', 'No se pudo descifrar un medio de pago: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * El cliente quita un medio de pago: se elimina en el proveedor y las suscripciones que lo usaban dejan de
     * renovarse automáticamente (el plan sigue vigente hasta el fin del período pagado).
     */
    public function remove(int $userId, int $methodId): bool
    {
        $row = model(PaymentMethodModel::class)->where(['id' => $methodId, 'user_id' => $userId])->first();
        if ($row === null) {
            return false;
        }

        $token = $this->token($methodId);
        try {
            $gateway = service('payments')->gateway((string) $row['provider']);
            if ($token !== null && $gateway instanceof RecurringGatewayInterface) {
                $gateway->removeStoredMethod($token, $userId);
            }
        } catch (Throwable $e) {
            // Si el proveedor no responde igual se quita de aquí: el cliente manda sobre su medio de pago.
            log_message('warning', 'No se pudo eliminar el medio de pago en el proveedor: ' . $e->getMessage());
        }

        db_connect()->table('subscriptions')->where('payment_method_id', $methodId)->update(['auto_renew' => 0, 'payment_method_id' => null, 'next_renewal_attempt_at' => null, 'renewal_attempts' => 0]);
        model(PaymentMethodModel::class)->delete($methodId);
        service('plans')->flush();
        service('audit')->log('payment_method_removed', 'payment_method', $methodId, [], [], [], $userId);

        return true;
    }
}
