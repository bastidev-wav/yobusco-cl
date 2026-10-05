<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Blueprint;
use App\Database\YoMigration;

/**
 * Cobro recurrente: métodos de pago guardados (solo el token del proveedor, nunca la tarjeta) y datos de renovación
 * automática en las suscripciones. Aditiva.
 */
class AddRecurringBilling extends YoMigration
{
    protected function tableList(): array
    {
        return ['payment_methods'];
    }

    public function up(): void
    {
        $this->make('payment_methods', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->string('provider', 30);
            $t->text('token_encrypted', false);                // token del proveedor, cifrado (no sirve fuera del comercio)
            $t->char('token_hash', 64);                        // para no duplicar el mismo medio de pago
            $t->string('brand', 30, true);
            $t->char('last4', 4, true);
            $t->tinyInt('exp_month', true, true);
            $t->smallInt('exp_year', true, true);
            $t->timestamps();
            $t->softDeletes();
            $t->index('user_id', 'deleted_at');
            $t->unique('user_id', 'token_hash');
        });

        $this->db->query('ALTER TABLE `subscriptions`
            ADD COLUMN `auto_renew` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `cancel_at_period_end`,
            ADD COLUMN `payment_method_id` BIGINT UNSIGNED NULL AFTER `auto_renew`,
            ADD COLUMN `renewal_attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER `payment_method_id`,
            ADD COLUMN `next_renewal_attempt_at` DATETIME NULL AFTER `renewal_attempts`,
            ADD KEY `subscriptions_auto_renew_idx` (`auto_renew`, `status`, `current_period_end`),
            ADD CONSTRAINT `subscriptions_payment_method_fk` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE SET NULL');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE `subscriptions`
            DROP FOREIGN KEY `subscriptions_payment_method_fk`,
            DROP KEY `subscriptions_auto_renew_idx`,
            DROP COLUMN `next_renewal_attempt_at`, DROP COLUMN `renewal_attempts`, DROP COLUMN `payment_method_id`, DROP COLUMN `auto_renew`');

        parent::down();
    }
}
