<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Blueprint;
use App\Database\YoMigration;

/**
 * Monetización: planes, suscripciones, pagos y créditos.
 * Nunca se almacenan datos de tarjetas: solo referencias del proveedor.
 */
class CreateBillingTables extends YoMigration
{
    protected function tableList(): array
    {
        return [
            'plans', 'plan_features', 'credit_packages', 'subscriptions', 'subscription_items',
            'payments', 'credits', 'credit_transactions', 'promo_codes', 'promo_redemptions',
        ];
    }

    public function up(): void
    {
        $this->make('plans', static function (Blueprint $t): void {
            $t->id();
            $t->string('code', 30);
            $t->string('name', 80);
            $t->string('tagline', 160, true);
            $t->text('description');
            $t->int('price_monthly', true, false, 0);
            $t->int('price_yearly', true, true);
            $t->char('currency', 3, false, 'CLP');
            $t->bool('is_custom_price', 0);
            $t->bool('is_popular', 0);
            $t->bool('is_public', 1);
            $t->bool('is_active', 1);
            $t->enum('audience', ['all', 'professional', 'business'], 'all');
            $t->int('position', true, false, 0);
            $t->timestamps();
            $t->unique('code');
        });

        $this->make('plan_features', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('plan_id', 'plans');
            $t->string('feature_key', 60);
            $t->string('feature_value', 60);
            $t->unique('plan_id', 'feature_key');
        });

        $this->make('credit_packages', static function (Blueprint $t): void {
            $t->id();
            $t->string('name', 80);
            $t->int('credits', true, false, 0);
            $t->int('bonus_credits', true, false, 0);
            $t->int('price_clp', true, false, 0);
            $t->bool('is_active', 1);
            $t->string('promo_label', 60, true);
            $t->int('position', true, false, 0);
            $t->timestamps();
        });

        $this->make('subscriptions', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->foreignId('plan_id', 'plans', false, 'RESTRICT');
            $t->enum('status', ['pending', 'trialing', 'active', 'past_due', 'cancelled', 'expired'], 'pending');
            $t->enum('billing_cycle', ['monthly', 'yearly'], 'monthly');
            $t->dateTime('current_period_start');
            $t->dateTime('current_period_end');
            $t->bool('cancel_at_period_end', 0);
            $t->dateTime('cancelled_at');
            $t->string('provider', 30, true);
            $t->string('provider_subscription_id', 120, true);
            $t->int('price_at_signup', true, false, 0);
            $t->char('currency', 3, false, 'CLP');
            $t->json('metadata');
            $t->timestamps();
            $t->index('user_id', 'status');
            $t->index('current_period_end');
        });

        $this->make('subscription_items', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('subscription_id', 'subscriptions');
            $t->enum('item_type', ['plan', 'addon', 'credits_pack'], 'plan');
            $t->string('description', 190);
            $t->int('quantity', true, false, 1);
            $t->int('unit_price', true, false, 0);
            $t->int('total', true, false, 0);
            $t->string('feature_key', 60, true);
            $t->string('feature_value', 60, true);
            $t->json('metadata');
            $t->dateTime('created_at');
        });

        $this->make('payments', static function (Blueprint $t): void {
            $t->id();
            $t->string('transaction_id', 64);
            $t->foreignId('user_id', 'users', false, 'RESTRICT');
            $t->enum('purpose', ['subscription', 'credits', 'promotion', 'other'], 'other');
            $t->foreignId('plan_id', 'plans', true, 'SET NULL');
            $t->foreignId('credit_package_id', 'credit_packages', true, 'SET NULL');
            $t->foreignId('subscription_id', 'subscriptions', true, 'SET NULL');
            $t->string('provider', 30);
            $t->string('provider_reference', 120, true);
            $t->decimal('amount', 14, 2, false, 0);
            $t->char('currency', 3, false, 'CLP');
            $t->enum('status', ['pending', 'authorized', 'paid', 'failed', 'cancelled', 'refunded'], 'pending');
            $t->dateTime('paid_at');
            $t->string('failure_reason', 255, true);
            $t->json('metadata');
            $t->string('ip', 45, true);
            $t->timestamps();
            $t->unique('transaction_id');
            $t->index('user_id', 'status');
            $t->index('provider', 'provider_reference');
            $t->index('status', 'created_at');
        });

        $this->make('credits', static function (Blueprint $t): void {
            $t->foreignId('user_id', 'users');
            $t->primary('user_id');
            $t->int('balance', false, false, 0);
            $t->int('lifetime_earned', true, false, 0);
            $t->int('lifetime_spent', true, false, 0);
            $t->timestamps();
        });

        $this->make('credit_transactions', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->enum('type', ['purchase', 'spend', 'bonus', 'refund', 'promo', 'adjustment', 'monthly_grant'], 'purchase');
            $t->int('amount', false, false, 0);
            $t->int('balance_after', false, false, 0);
            $t->string('description', 255);
            $t->string('reference_type', 40, true);
            $t->bigInt('reference_id', true, true);
            $t->foreignId('payment_id', 'payments', true, 'SET NULL');
            $t->foreignId('created_by', 'users', true, 'SET NULL');
            $t->dateTime('created_at', false);
            $t->index('user_id', 'created_at');
        });

        $this->make('promo_codes', static function (Blueprint $t): void {
            $t->id();
            $t->string('code', 40);
            $t->string('description', 190, true);
            $t->int('credits', true, false, 0);
            $t->int('max_uses', true, true);
            $t->int('used_count', true, false, 0);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->bool('is_active', 1);
            $t->timestamps();
            $t->unique('code');
        });

        $this->make('promo_redemptions', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('promo_code_id', 'promo_codes');
            $t->foreignId('user_id', 'users');
            $t->dateTime('created_at');
            $t->unique('promo_code_id', 'user_id');
        });
    }
}
