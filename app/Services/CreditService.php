<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CreditPackageModel;
use App\Models\CreditTransactionModel;
use App\Models\PromoCodeModel;
use App\Models\PromoRedemptionModel;

/**
 * Saldo de créditos: compra, uso (destacar/promocionar), bonos, promociones e historial.
 * Las operaciones de saldo son atómicas (UPDATE condicionado) y siempre dejan un movimiento.
 */
class CreditService
{
    public function balance(int $userId): int
    {
        $row = db_connect()->table('credits')->select('balance')->where('user_id', $userId)->get()->getRowArray();

        return (int) ($row['balance'] ?? 0);
    }

    /**
     * Suma créditos y registra el movimiento. Devuelve el nuevo saldo.
     */
    public function grant(
        int $userId,
        int $amount,
        string $type = 'bonus',
        string $description = '',
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?int $paymentId = null,
        ?int $createdBy = null,
    ): int {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('El monto a abonar debe ser positivo.');
        }

        $db = db_connect();
        $db->transStart();

        $this->ensureRow($userId);
        $db->query('UPDATE credits SET balance = balance + ?, lifetime_earned = lifetime_earned + ?, updated_at = ? WHERE user_id = ?', [$amount, $amount, now_db(), $userId]);
        $balance = $this->balance($userId);

        model(CreditTransactionModel::class)->insert([
            'user_id' => $userId, 'type' => $type, 'amount' => $amount, 'balance_after' => $balance,
            'description' => mb_substr($description ?: 'Abono de créditos', 0, 255),
            'reference_type' => $referenceType, 'reference_id' => $referenceId,
            'payment_id' => $paymentId, 'created_by' => $createdBy,
        ]);

        $db->transComplete();

        return $balance;
    }

    /**
     * Descuenta créditos si hay saldo suficiente (atómico). No permite saldo negativo.
     */
    public function spend(int $userId, int $amount, string $description, ?string $referenceType = null, ?int $referenceId = null): bool
    {
        if ($amount <= 0) {
            return true;
        }

        $db = db_connect();
        $db->transStart();

        $db->query('UPDATE credits SET balance = balance - ?, lifetime_spent = lifetime_spent + ?, updated_at = ? WHERE user_id = ? AND balance >= ?', [$amount, $amount, now_db(), $userId, $amount]);

        if ($db->affectedRows() !== 1) {
            $db->transComplete();

            return false;
        }

        model(CreditTransactionModel::class)->insert([
            'user_id' => $userId, 'type' => 'spend', 'amount' => -$amount, 'balance_after' => $this->balance($userId),
            'description' => mb_substr($description, 0, 255), 'reference_type' => $referenceType, 'reference_id' => $referenceId,
        ]);

        $db->transComplete();

        return $db->transStatus();
    }

    /**
     * Ajuste manual por un administrador (positivo o negativo). Siempre auditado.
     */
    public function adjust(int $userId, int $amount, string $reason, int $adminId): int
    {
        if ($amount === 0) {
            return $this->balance($userId);
        }

        if ($amount > 0) {
            $balance = $this->grant($userId, $amount, 'adjustment', $reason, 'admin', $adminId, null, $adminId);
        } else {
            $current = $this->balance($userId);
            $take    = min(abs($amount), $current);
            $this->spend($userId, $take, 'Ajuste: ' . $reason, 'admin', $adminId);
            $balance = $this->balance($userId);
        }

        service('audit')->log('credits_adjusted', 'user', $userId, [], ['amount' => $amount, 'reason' => $reason], [], $adminId);

        return $balance;
    }

    /**
     * @return list<\App\Entities\Notification|array<string, mixed>>
     */
    public function history(int $userId, int $limit = 50, int $offset = 0): array
    {
        return model(CreditTransactionModel::class)->where('user_id', $userId)->orderBy('id', 'DESC')->findAll($limit, $offset);
    }

    /** @return list<array<string, mixed>> */
    public function packages(bool $onlyActive = true): array
    {
        $builder = model(CreditPackageModel::class);
        if ($onlyActive) {
            $builder->where('is_active', 1);
        }

        return $builder->orderBy('position', 'ASC')->findAll();
    }

    /**
     * Canjea un código promocional (una vez por usuario).
     *
     * @return array{ok: bool, error?: string, credits?: int}
     */
    public function redeemPromo(int $userId, string $code): array
    {
        $code  = strtoupper(trim($code));
        $promo = model(PromoCodeModel::class)->where('code', $code)->first();

        if ($promo === null || ! $promo['is_active']) {
            return ['ok' => false, 'error' => 'El código no es válido.'];
        }
        if (! empty($promo['starts_at']) && strtotime($promo['starts_at']) > time()) {
            return ['ok' => false, 'error' => 'Este código aún no está vigente.'];
        }
        if (! empty($promo['ends_at']) && strtotime($promo['ends_at']) < time()) {
            return ['ok' => false, 'error' => 'Este código ya venció.'];
        }
        if ($promo['max_uses'] !== null && (int) $promo['used_count'] >= (int) $promo['max_uses']) {
            return ['ok' => false, 'error' => 'Este código alcanzó su máximo de usos.'];
        }

        $already = model(PromoRedemptionModel::class)->where(['promo_code_id' => $promo['id'], 'user_id' => $userId])->countAllResults();
        if ($already > 0) {
            return ['ok' => false, 'error' => 'Ya canjeaste este código.'];
        }

        // El cupo se reserva con un UPDATE condicional (atómico): dos canjes simultáneos no pueden sobrepasar `max_uses`,
        // y la clave única (código, usuario) impide canjear dos veces el mismo código aunque lleguen a la vez.
        $db = db_connect();
        $db->transStart();
        $db->query('UPDATE promo_codes SET used_count = used_count + 1 WHERE id = ? AND (max_uses IS NULL OR used_count < max_uses)', [$promo['id']]);
        $reserved = $db->affectedRows() === 1;

        try {
            if ($reserved) {
                model(PromoRedemptionModel::class)->insert(['promo_code_id' => $promo['id'], 'user_id' => $userId]);
            }
        } catch (\Throwable) {
            $reserved = false;
        }

        if (! $reserved) {
            $db->transRollback();

            return ['ok' => false, 'error' => 'Este código ya no está disponible para ti.'];
        }
        $db->transComplete();

        $this->grant($userId, (int) $promo['credits'], 'promo', 'Código promocional ' . $code, 'promo_code', (int) $promo['id']);

        return ['ok' => true, 'credits' => (int) $promo['credits']];
    }

    private function ensureRow(int $userId): void
    {
        $exists = db_connect()->table('credits')->where('user_id', $userId)->countAllResults();
        if ($exists === 0) {
            db_connect()->table('credits')->insert(['user_id' => $userId, 'balance' => 0, 'lifetime_earned' => 0, 'lifetime_spent' => 0, 'created_at' => now_db(), 'updated_at' => now_db()]);
        }
    }
}
