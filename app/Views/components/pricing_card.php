<?php
/**
 * Tarjeta de plan. @var \App\Entities\Plan $plan @var array<string,int|bool> $features @var string|null $current código del plan actual
 * @var string $cycle monthly|yearly
 */
$cycle    = $cycle ?? 'monthly';
$price    = $cycle === 'yearly' && $plan->price_yearly ? (int) round($plan->price_yearly / 12) : $plan->price_monthly;
$popular  = $plan->is_popular;
$isCurrent = ($current ?? '') === $plan->code;
// Beneficios que todavía no existen se muestran como "próximamente" para no prometer algo que no está (hoy: ninguno).
$soon     = [];
$bullets  = [
    ['rocket', (int) $features['max_active_listings'] === -1 ? 'Publicaciones ilimitadas' : 'Hasta ' . (int) $features['max_active_listings'] . ' publicaciones activas'],
    ['images', 'Hasta ' . (int) $features['max_images_per_listing'] . ' fotos por publicación'],
    ['calendar-days', 'Vigencia de ' . (int) $features['listing_duration_days'] . ' días'],
];
if ((int) $features['monthly_credits'] > 0) { $bullets[] = ['coins', (int) $features['monthly_credits'] . ' créditos incluidos al mes']; }
if ((int) $features['promotion_discount_pct'] > 0) { $bullets[] = ['percent', (int) $features['promotion_discount_pct'] . '% de descuento en promociones']; }
if ($features['can_receive_leads']) { $bullets[] = ['bell', 'Avisos de solicitudes que coinciden']; }
if ((int) $features['analytics_level'] > 0) { $bullets[] = ['chart-line', (int) $features['analytics_level'] === 2 ? 'Estadísticas avanzadas' : 'Estadísticas básicas']; }
if ($features['can_use_ai']) { $bullets[] = ['wand-magic-sparkles', 'Asistente con IA']; }
if ($features['can_create_business_profile']) { $bullets[] = ['building', 'Perfil de empresa, sucursales y equipo']; }
if ($features['priority_support']) { $bullets[] = ['headset', 'Soporte prioritario']; }
if ($features['api_access']) { $bullets[] = ['plug', 'Acceso por API e integraciones']; }
?>
<div class="relative flex flex-col rounded-[var(--radius-card)] border bg-surface p-6 <?= $popular ? 'border-brand shadow-pop ring-2 ring-brand/40 lg:-translate-y-2' : 'border-line shadow-card' ?>">
    <?php if ($popular): ?><span class="absolute -top-3 left-1/2 -translate-x-1/2 badge-solid px-3 py-1 text-xs shadow-sm"><?= icon('fire') ?>Más popular</span><?php endif; ?>
    <h3 class="text-lg font-extrabold"><?= esc($plan->name) ?></h3>
    <p class="mt-1 min-h-10 text-sm text-muted"><?= esc((string) $plan->tagline) ?></p>
    <div class="mt-5">
        <?php if ($plan->is_custom_price): ?>
            <p class="text-3xl font-extrabold tracking-tight">A convenir</p>
            <p class="text-xs text-muted">Precio personalizado</p>
        <?php elseif ($plan->isFree()): ?>
            <p class="text-4xl font-extrabold tracking-tight">$0</p>
            <p class="text-xs text-muted">Gratis para siempre</p>
        <?php else: ?>
            <p class="text-4xl font-extrabold tracking-tight"><?= esc(money($price)) ?><span class="text-sm font-semibold text-muted"> /mes</span></p>
            <p class="text-xs text-muted"><?= $cycle === 'yearly' ? 'Facturado anualmente: ' . money($plan->price_yearly) : 'Facturación mensual · IVA incluido' ?></p>
        <?php endif; ?>
    </div>
    <ul class="mt-6 flex-1 space-y-2.5 text-sm">
        <?php foreach ($bullets as [$ic, $text]): ?>
            <li class="flex items-start gap-2.5"><span class="mt-0.5 text-success"><?= icon('circle-check') ?></span><span><?= esc($text) ?><?php if (in_array($text, $soon, true)): ?> <span class="badge-neutral ml-1 align-middle">Próximamente</span><?php endif; ?></span></li>
        <?php endforeach; ?>
    </ul>
    <div class="mt-7">
        <?php if ($isCurrent): ?>
            <span class="btn-outline w-full cursor-default opacity-70"><?= icon('check') ?>Tu plan actual</span>
        <?php elseif ($plan->is_custom_price): ?>
            <a href="mailto:<?= esc((string) setting('site.contact_email'), 'attr') ?>?subject=Plan%20Business%2B" class="btn-outline w-full">Contactar ventas</a>
        <?php elseif ($plan->isFree()): ?>
            <a href="<?= site_url(is_logged_in() ? 'cuenta' : 'registro') ?>" class="btn-outline w-full"><?= is_logged_in() ? 'Seguir con Gratis' : 'Empezar gratis' ?></a>
        <?php else: ?>
            <form action="<?= site_url('planes/' . $plan->code . '/suscribir') ?>" method="post"><?= csrf_field() ?>
                <input type="hidden" name="cycle" value="<?= esc($cycle, 'attr') ?>">
                <?php if (! empty($recurring)): ?>
                    <label class="mb-3 flex cursor-pointer items-start gap-2 text-xs text-muted"><input type="checkbox" name="auto_renew" value="1" class="mt-0.5 size-4 accent-brand"><span>Renovar automáticamente. Guardamos tu tarjeta de forma segura en el proveedor de pago y puedes desactivarlo cuando quieras.</span></label>
                <?php endif; ?>
                <button type="submit" class="<?= $popular ? 'btn-primary' : 'btn-dark' ?> w-full">Elegir <?= esc($plan->name) ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>
