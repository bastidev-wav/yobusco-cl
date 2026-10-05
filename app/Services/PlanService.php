<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Plan;
use App\Entities\Subscription;
use App\Models\PlanFeatureModel;
use App\Models\PlanModel;
use App\Models\SubscriptionItemModel;
use App\Models\SubscriptionModel;
use Config\Features;
use Throwable;

/**
 * Planes SaaS y suscripciones. Los límites NO están en los controladores: viven en
 * `plan_features` (editable desde Administración) y se consultan vía FeatureGateService.
 */
class PlanService
{
    private const FREE_CODE = 'free';

    /** @var array<int, array<string, int|bool>> */
    private array $featureMemo = [];

    // ------------------------------------------------------------------
    // Catálogo
    // ------------------------------------------------------------------

    /**
     * @return list<Plan>
     */
    public function all(bool $publicOnly = true): array
    {
        $builder = model(PlanModel::class)->where('is_active', 1);
        if ($publicOnly) {
            $builder->where('is_public', 1);
        }

        return $builder->orderBy('position', 'ASC')->findAll();
    }

    public function find(int|string $idOrCode): ?Plan
    {
        $model = model(PlanModel::class);

        return is_int($idOrCode) ? $model->find($idOrCode) : $model->where('code', $idOrCode)->first();
    }

    public function freePlan(): Plan
    {
        $plan = $this->find(self::FREE_CODE);
        if ($plan === null) {
            throw new \RuntimeException('No existe el plan gratuito. Ejecuta los seeders (php spark db:seed DatabaseSeeder).');
        }

        return $plan;
    }

    /**
     * Features tipadas de un plan: bool => bool, int => int (-1 ilimitado).
     *
     * @return array<string, int|bool>
     */
    public function features(int $planId): array
    {
        if (isset($this->featureMemo[$planId])) {
            return $this->featureMemo[$planId];
        }

        $defs   = config(Features::class)->definitions;
        $values = [];
        foreach (model(PlanFeatureModel::class)->where('plan_id', $planId)->findAll() as $row) {
            $key = $row['feature_key'];
            if (! isset($defs[$key])) {
                continue;
            }
            $values[$key] = $defs[$key]['type'] === 'bool' ? $row['feature_value'] === '1' : (int) $row['feature_value'];
        }

        // Features sin valor configurado se consideran deshabilitadas / 0.
        foreach ($defs as $key => $def) {
            $values[$key] ??= $def['type'] === 'bool' ? false : 0;
        }

        return $this->featureMemo[$planId] = $values;
    }

    /**
     * Matriz de comparación para /planes.
     *
     * @return array{plans: list<Plan>, groups: array<string, list<array{key: string, label: string, type: string, values: array<int, int|bool>}>>}
     */
    public function comparison(): array
    {
        $plans  = $this->all();
        $defs   = config(Features::class)->definitions;
        $groups = [];

        foreach ($defs as $key => $def) {
            $values = [];
            foreach ($plans as $plan) {
                $values[$plan->id] = $this->features($plan->id)[$key];
            }
            $groups[$def['group']][] = ['key' => $key, 'label' => $def['label'], 'type' => $def['type'], 'options' => $def['options'] ?? null, 'values' => $values];
        }

        return ['plans' => $plans, 'groups' => $groups];
    }

    // ------------------------------------------------------------------
    // Plan efectivo de un usuario
    // ------------------------------------------------------------------

    public function activeSubscription(int $userId): ?Subscription
    {
        $sub = model(SubscriptionModel::class)->where('user_id', $userId)
            ->whereIn('status', ['active', 'trialing', 'past_due'])
            ->orderBy('id', 'DESC')->first();

        return $sub !== null && $sub->isActive() ? $sub : null;
    }

    public function planFor(int $userId): Plan
    {
        $sub = $this->activeSubscription($userId);

        return ($sub !== null ? $this->find($sub->plan_id) : null) ?? $this->freePlan();
    }

    /**
     * Features efectivas del usuario: plan + complementos (subscription_items tipo `addon`).
     *
     * @return array<string, int|bool>
     */
    public function featuresForUser(int $userId): array
    {
        $plan     = $this->planFor($userId);
        $features = $this->features($plan->id);
        $sub      = $this->activeSubscription($userId);

        if ($sub === null) {
            return $features;
        }

        $defs = config(Features::class)->definitions;
        foreach (model(SubscriptionItemModel::class)->where(['subscription_id' => $sub->id, 'item_type' => 'addon'])->findAll() as $item) {
            $key = $item['feature_key'];
            if ($key === null || ! isset($defs[$key])) {
                continue;
            }

            if ($defs[$key]['type'] === 'bool') {
                $features[$key] = $features[$key] || $item['feature_value'] === '1';
            } elseif ((int) $features[$key] !== Features::UNLIMITED) {
                $features[$key] = (int) $features[$key] + ((int) $item['feature_value'] * max((int) $item['quantity'], 1));
            }
        }

        return $features;
    }

    // ------------------------------------------------------------------
    // Ciclo de vida de suscripciones
    // ------------------------------------------------------------------

    /**
     * Activa un plan pagado (llamado al confirmarse el pago). Reemplaza cualquier
     * suscripción vigente: no se prorratea (el nuevo período parte hoy).
     */
    public function activate(int $userId, Plan $plan, string $cycle, string $provider, ?string $providerRef = null, ?int $pricePaid = null): Subscription
    {
        $db    = db_connect();
        $subs  = model(SubscriptionModel::class);
        $cycle = $cycle === 'yearly' && $plan->price_yearly !== null ? 'yearly' : 'monthly';
        $price = $pricePaid ?? ($cycle === 'yearly' ? (int) $plan->price_yearly : $plan->price_monthly);

        $db->transStart();

        $subs->where('user_id', $userId)->whereIn('status', ['active', 'trialing', 'past_due', 'pending'])
            ->set(['status' => 'cancelled', 'cancelled_at' => now_db(), 'cancel_at_period_end' => 0])->update();

        $subId = $subs->insert([
            'user_id' => $userId, 'plan_id' => $plan->id, 'status' => 'active', 'billing_cycle' => $cycle,
            'current_period_start' => now_db(), 'current_period_end' => now_db($cycle === 'yearly' ? 365 * 86400 : 30 * 86400),
            'cancel_at_period_end' => 0, 'provider' => $provider, 'provider_subscription_id' => $providerRef,
            'price_at_signup' => $price, 'currency' => 'CLP',
        ], true);

        model(SubscriptionItemModel::class)->insert([
            'subscription_id' => $subId, 'item_type' => 'plan',
            'description' => 'Plan ' . $plan->name . ' (' . ($cycle === 'yearly' ? 'anual' : 'mensual') . ')',
            'quantity' => 1, 'unit_price' => $price, 'total' => $price,
        ]);

        $db->transComplete();

        $this->featureMemo = [];
        $this->grantPlanCredits($userId, $plan, (int) $subId);

        service('audit')->log('subscription_activated', 'subscription', (int) $subId, [], ['plan' => $plan->code, 'cycle' => $cycle], [], $userId);
        service('analytics')->track('subscribe', ['user_id' => $userId, 'value' => $price, 'meta' => ['plan' => $plan->code]]);

        return $subs->find($subId);
    }

    /**
     * Renovación de una suscripción ya existente tras un cobro automático exitoso: el período continúa donde terminó
     * el anterior (sin huecos ni solapes), se reinician los reintentos y se entregan los créditos del nuevo período.
     */
    public function extend(Subscription $sub): Subscription
    {
        $days  = $sub->billing_cycle === 'yearly' ? 365 : 30;
        $start = $sub->current_period_end !== null ? $sub->current_period_end->getTimestamp() : time();

        // Si se cobró muy tarde (el período anterior terminó hace más de un día), el nuevo parte hoy.
        if ($start < time() - 86400) {
            $start = time();
        }

        model(SubscriptionModel::class)->update($sub->id, [
            'status' => 'active', 'current_period_start' => date('Y-m-d H:i:s', $start), 'current_period_end' => date('Y-m-d H:i:s', $start + $days * 86400),
            'renewal_attempts' => 0, 'next_renewal_attempt_at' => null,
        ]);

        $this->featureMemo = [];
        $fresh = model(SubscriptionModel::class)->find($sub->id);
        $plan  = $this->find($fresh->plan_id);
        if ($plan !== null) {
            $this->grantPlanCredits($fresh->user_id, $plan, $fresh->id);
        }

        service('audit')->log('subscription_renewed', 'subscription', $fresh->id, [], ['period_end' => (string) $fresh->current_period_end], [], $fresh->user_id);
        service('analytics')->track('renew', ['user_id' => $fresh->user_id, 'value' => $fresh->price_at_signup, 'meta' => ['plan_id' => $fresh->plan_id]]);

        return $fresh;
    }

    /** Activa la renovación automática de una suscripción con un medio de pago guardado. */
    public function enableAutoRenew(int $subscriptionId, int $paymentMethodId): void
    {
        model(SubscriptionModel::class)->update($subscriptionId, ['auto_renew' => 1, 'payment_method_id' => $paymentMethodId, 'renewal_attempts' => 0, 'next_renewal_attempt_at' => null, 'cancel_at_period_end' => 0, 'cancelled_at' => null]);
        service('audit')->log('auto_renew_enabled', 'subscription', $subscriptionId, [], ['payment_method_id' => $paymentMethodId]);
    }

    /** Desactiva la renovación automática (el plan sigue hasta el fin del período; el medio de pago queda guardado). */
    public function disableAutoRenew(int $userId): bool
    {
        $sub = $this->activeSubscription($userId);
        if ($sub === null || ! $sub->auto_renew) {
            return false;
        }

        model(SubscriptionModel::class)->update($sub->id, ['auto_renew' => 0, 'next_renewal_attempt_at' => null, 'renewal_attempts' => 0]);
        service('audit')->log('auto_renew_disabled', 'subscription', $sub->id, [], [], [], $userId);

        return true;
    }
    /** Créditos mensuales incluidos en el plan (feature `monthly_credits`). */
    public function grantPlanCredits(int $userId, Plan $plan, int $subscriptionId): void
    {
        $credits = (int) ($this->features($plan->id)['monthly_credits'] ?? 0);
        if ($credits > 0) {
            service('credits')->grant($userId, $credits, 'monthly_grant', 'Créditos incluidos en el plan ' . $plan->name, 'subscription', $subscriptionId);
        }
    }

    public function cancel(int $userId, bool $atPeriodEnd = true): bool
    {
        $sub = $this->activeSubscription($userId);
        if ($sub === null) {
            return false;
        }

        // Cancelar siempre apaga el cobro automático (reactivarlo es registrar la tarjeta de nuevo).
        $stopRenewal = ['auto_renew' => 0, 'next_renewal_attempt_at' => null, 'renewal_attempts' => 0];
        model(SubscriptionModel::class)->update($sub->id, $atPeriodEnd
            ? ['cancel_at_period_end' => 1, 'cancelled_at' => now_db()] + $stopRenewal
            : ['status' => 'cancelled', 'cancelled_at' => now_db(), 'cancel_at_period_end' => 0] + $stopRenewal);

        $this->featureMemo = [];
        service('audit')->log('subscription_cancelled', 'subscription', $sub->id, [], ['at_period_end' => $atPeriodEnd], [], $userId);

        return true;
    }

    /**
     * Mantenimiento periódico (comando `subscriptions:process`): avisos de renovación,
     * paso a `past_due` y expiración tras el período de gracia.
     *
     * @return array{reminded: int, past_due: int, expired: int}
     */
    public function processRenewals(int $graceDays = 5, int $reminderDays = 3): array
    {
        $db    = db_connect();
        $stats = ['reminded' => 0, 'past_due' => 0, 'expired' => 0];

        // 1) Recordatorio previo al vencimiento (una sola vez: se marca en metadata).
        $soon = model(SubscriptionModel::class)->where('status', 'active')->where('cancel_at_period_end', 0)
            ->where('current_period_end <=', now_db($reminderDays * 86400))->where('current_period_end >', now_db())->findAll();

        foreach ($soon as $sub) {
            $meta = $sub->metadata ?? [];
            if (! empty($meta['reminded_for'] ) && $meta['reminded_for'] === (string) $sub->current_period_end) {
                continue;
            }
            $meta['reminded_for'] = (string) $sub->current_period_end;
            model(SubscriptionModel::class)->update($sub->id, ['metadata' => $meta]);

            $method = $sub->auto_renew && $sub->payment_method_id !== null ? service('paymentMethods')->find($sub->payment_method_id) : null;
            if ($method !== null) {
                service('notifications')->notify($sub->user_id, 'renewal', [
                    'title' => 'Renovaremos tu plan automáticamente',
                    'body'  => 'El ' . date_es((string) $sub->current_period_end) . ' cobraremos ' . money($sub->price_at_signup) . ' a tu ' . ($method['brand'] ?: 'tarjeta') . ($method['last4'] ? ' ••••' . $method['last4'] : '') . '. Puedes desactivarlo cuando quieras.',
                    'url'   => site_url('cuenta/plan'),
                ]);
            } else {
                service('notifications')->notify($sub->user_id, 'renewal', [
                    'title' => 'Tu plan vence pronto',
                    'body'  => 'Renueva tu suscripción para no perder tus beneficios.',
                    'url'   => site_url('planes'),
                ]);
            }
            $stats['reminded']++;
        }

        // 2) Cancelaciones programadas y vencidas sin renovación.
        $due = model(SubscriptionModel::class)->whereIn('status', ['active', 'trialing'])->where('current_period_end <=', now_db())->findAll();
        foreach ($due as $sub) {
            if ($sub->cancel_at_period_end) {
                model(SubscriptionModel::class)->update($sub->id, ['status' => 'expired']);
                $stats['expired']++;
            } else {
                model(SubscriptionModel::class)->update($sub->id, ['status' => 'past_due']);
                $stats['past_due']++;
            }
        }

        // 3) past_due con período de gracia agotado => expira.
        // Con renovación automática y un reintento de cobro programado todavía no vence: primero se agotan los reintentos.
        $overdue = model(SubscriptionModel::class)->where('status', 'past_due')->where('current_period_end <=', now_db(-$graceDays * 86400))
            ->groupStart()->where('auto_renew', 0)->orWhere('next_renewal_attempt_at', null)->groupEnd()->findAll();
        foreach ($overdue as $sub) {
            model(SubscriptionModel::class)->update($sub->id, ['status' => 'expired', 'auto_renew' => 0, 'next_renewal_attempt_at' => null]);
            service('notifications')->notify($sub->user_id, 'renewal', [
                'title' => 'Tu suscripción expiró',
                'body'  => 'Volviste al plan Gratis. Puedes reactivar tu plan cuando quieras.',
                'url'   => site_url('planes'),
            ]);
            $stats['expired']++;
        }

        $this->featureMemo = [];

        return $stats;
    }

    public function flush(): void
    {
        $this->featureMemo = [];
    }
}
