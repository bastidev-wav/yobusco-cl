<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
/** @var \App\Entities\Plan $plan @var \App\Entities\Subscription|null $subscription */
$fmt = static function (string $key, $value, array $def): string {
    if (($def['type'] ?? 'int') === 'bool') {
        return $value ? 'Incluido' : 'No incluido';
    }
    if (isset($def['options'][(int) $value])) {
        return $def['options'][(int) $value];
    }

    return (int) $value === -1 ? 'Ilimitado' : number_es((int) $value);
};
$groups = [];
foreach ($definitions as $key => $def) {
    $groups[$def['group']][$key] = $def;
}
$statusLabels = ['pending' => ['Pendiente', 'badge-warning'], 'authorized' => ['Autorizado', 'badge-info'], 'paid' => ['Pagado', 'badge-success'], 'failed' => ['Fallido', 'badge-danger'], 'cancelled' => ['Cancelado', 'badge-neutral'], 'refunded' => ['Reembolsado', 'badge-neutral']];
$purposeLabels = ['subscription' => 'Suscripción', 'credits' => 'Créditos', 'promotion' => 'Promoción', 'other' => 'Otro'];
$maxListings = (int) ($features['max_active_listings'] ?? 0);
$maxQuotes   = (int) ($features['max_quotes_per_month'] ?? 0);
$maxFeatured = (int) ($features['max_featured_listings'] ?? 0);
$bar = static function (string $label, int $used, int $max): string {
    $pct  = $max > 0 ? min(100, (int) round($used / $max * 100)) : ($max === -1 ? 8 : 100);
    $tone = $pct >= 90 && $max > 0 ? 'bg-danger' : ($pct >= 70 && $max > 0 ? 'bg-warning' : 'bg-brand');

    return '<div><div class="flex items-baseline justify-between text-sm"><span class="font-semibold">' . esc($label) . '</span><span class="text-muted">' . $used . ' / ' . ($max === -1 ? 'ilimitado' : $max) . '</span></div>'
        . '<div class="mt-2 h-2 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-label="' . esc($label, 'attr') . '" aria-valuenow="' . $used . '" aria-valuemin="0" aria-valuemax="' . max($max, 0) . '"><div class="h-full rounded-full ' . $tone . '" x-data :style="{ width: \'' . $pct . '%\' }"></div></div></div>';
};
?>
<?= component('page_header', ['title' => 'Plan y suscripción', 'subtitle' => 'Revisa tu plan, tu uso del mes y tus pagos.', 'actions' => '<a href="' . site_url('planes') . '" class="btn-primary">' . icon('rocket') . 'Comparar planes</a>']) ?>

<div class="grid gap-6 xl:grid-cols-3">
    <section class="card p-6 xl:col-span-1">
        <p class="text-xs font-bold uppercase tracking-wide text-muted">Plan actual</p>
        <div class="mt-2 flex items-center gap-3"><h2 class="text-3xl font-extrabold"><?= esc($plan->name) ?></h2><?php if ($plan->is_popular): ?><span class="badge-brand">Más popular</span><?php endif; ?></div>
        <?php if ($plan->tagline): ?><p class="mt-1 text-sm text-muted"><?= esc($plan->tagline) ?></p><?php endif; ?>
        <p class="mt-4 text-2xl font-extrabold"><?= $plan->is_custom_price ? 'A medida' : ($plan->isFree() ? 'Gratis' : esc(money($subscription && $subscription->billing_cycle === 'yearly' && $plan->price_yearly ? $plan->price_yearly : $plan->price_monthly)) . '<span class="text-sm font-semibold text-muted"> / ' . ($subscription && $subscription->billing_cycle === 'yearly' ? 'año' : 'mes') . '</span>') ?></p>

        <?php if ($subscription): ?>
            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-muted">Estado</dt><dd class="text-right font-semibold"><?= $subscription->cancel_at_period_end ? 'Se cancelará al terminar el período' : ($subscription->status === 'past_due' ? 'Pago pendiente' : 'Activa') ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-muted"><?= $subscription->cancel_at_period_end ? 'Beneficios hasta' : ($subscription->status === 'past_due' ? 'Venció el' : ($subscription->auto_renew ? 'Próximo cobro' : 'Vence')) ?></dt><dd class="font-semibold"><?= esc(date_es((string) $subscription->current_period_end)) ?></dd></div>
                <div class="flex justify-between"><dt class="text-muted">Ciclo</dt><dd class="font-semibold"><?= $subscription->billing_cycle === 'yearly' ? 'Anual' : 'Mensual' ?></dd></div>
            </dl>
            <?php if (! $subscription->cancel_at_period_end): ?>
                <form action="<?= site_url('cuenta/plan/cancelar') ?>" method="post" class="mt-5" x-data="confirmForm('¿Cancelar la renovación? Mantendrás tus beneficios hasta el final del período pagado.')" @submit="submit($event)"><?= csrf_field() ?><button class="btn-outline btn-sm !text-danger">Cancelar renovación</button></form>
            <?php endif; ?>
        <?php else: ?>
            <p class="mt-4 rounded-xl bg-surface-2 p-3 text-sm text-muted">Estás en el plan gratuito. Mejora tu plan para publicar más, destacar y recibir avisos de solicitudes.</p>
            <a href="<?= site_url('planes') ?>" class="btn-primary mt-4 w-full">Ver planes</a>
        <?php endif; ?>
    </section>

    <section class="card space-y-5 p-6 xl:col-span-2">
        <h2 class="text-base font-bold">Tu uso</h2>
        <?= $bar('Publicaciones activas', (int) $usage['listings'], $maxListings) ?>
        <?= $bar('Cotizaciones enviadas este mes', (int) $usage['quotes'], $maxQuotes) ?>
        <?= $bar('Publicaciones destacadas', (int) $usage['featured'], $maxFeatured) ?>
        <p class="text-xs text-muted">Los límites se validan siempre en el servidor, según las condiciones vigentes de tu plan.</p>
    </section>
</div>

<?php
// Renovación automática: tarjeta de la suscripción (el token jamás llega a la vista: solo marca y últimos 4 dígitos).
$cardLabel = static fn (array $m): string => esc(($m['brand'] ?: 'Tarjeta') . ($m['last4'] ? ' ••••' . $m['last4'] : ''));
$subMethod = null;
foreach ($methods ?? [] as $m) {
    if ($subscription && (int) $m['id'] === (int) $subscription->payment_method_id) {
        $subMethod = $m;
    }
}
if ($subscription && ($recurring || $methods !== [])): ?>
<section class="card mt-6 p-6" aria-labelledby="renov">
    <h2 id="renov" class="text-base font-bold">Renovación automática</h2>

    <?php if ($subscription->auto_renew && $subMethod): ?>
        <?php if ($subscription->status === 'past_due'): ?>
            <p class="mt-3 rounded-xl bg-warning-soft p-3 text-sm text-warning" role="status"><?= icon('triangle-exclamation') ?> No pudimos cobrar tu renovación a tu <?= $cardLabel($subMethod) ?>.
                <?php if ($subscription->next_renewal_attempt_at): ?>Volveremos a intentarlo el <strong><?= esc(date_es((string) $subscription->next_renewal_attempt_at)) ?></strong>.<?php endif; ?> Si cambiaste de tarjeta, registra la nueva para cobrar al tiro.</p>
        <?php else: ?>
            <p class="mt-3 text-sm">Cobraremos <strong><?= esc(money((float) $subscription->price_at_signup)) ?></strong> a tu <?= $cardLabel($subMethod) ?> el <strong><?= esc(date_es((string) $subscription->current_period_end)) ?></strong> y tu plan seguirá activo sin que hagas nada.</p>
        <?php endif; ?>
        <div class="mt-4 flex flex-wrap gap-3">
            <?php if ($subscription->status === 'past_due'): ?>
                <form action="<?= site_url('cuenta/plan/renovacion/reintentar') ?>" method="post"><?= csrf_field() ?><button class="btn-primary btn-sm"><?= icon('rotate') ?>Reintentar el cobro ahora</button></form>
            <?php endif; ?>
            <form action="<?= site_url('cuenta/plan/renovacion/tarjeta') ?>" method="post"><?= csrf_field() ?><button class="btn-outline btn-sm"><?= icon('credit-card') ?>Cambiar tarjeta</button></form>
            <form action="<?= site_url('cuenta/plan/renovacion/desactivar') ?>" method="post" x-data="confirmForm('¿Desactivar la renovación automática? Conservas tus beneficios hasta el final del período pagado.')" @submit="submit($event)"><?= csrf_field() ?><button class="btn-outline btn-sm !text-danger">Desactivar</button></form>
        </div>
    <?php elseif ($recurring): ?>
        <p class="mt-3 text-sm text-muted"><?= $subscription->cancel_at_period_end
            ? 'Cancelaste la renovación, así que tus beneficios terminan en la fecha indicada. Si te arrepientes, registra una tarjeta y tu plan seguirá renovándose solo.'
            : 'Hoy renuevas a mano cada período. Activa la renovación automática y no vuelves a perder tus beneficios por olvido; la desactivas cuando quieras.' ?></p>
        <form action="<?= site_url('cuenta/plan/renovacion/tarjeta') ?>" method="post" class="mt-4"><?= csrf_field() ?><button class="btn-primary btn-sm"><?= icon('credit-card') ?>Registrar tarjeta y activar</button></form>
    <?php else: ?>
        <p class="mt-3 text-sm text-muted">Tu suscripción no se renueva sola: tus beneficios terminan en la fecha indicada.</p>
    <?php endif; ?>

    <?php if ($methods !== []): ?>
        <div class="mt-5 border-t border-line pt-4">
            <h3 class="text-xs font-bold uppercase tracking-wide text-muted">Tarjetas guardadas</h3>
            <ul class="mt-2 divide-y divide-line text-sm">
                <?php foreach ($methods as $m): ?>
                    <li class="flex items-center justify-between gap-3 py-2"><span><?= icon('credit-card') ?> <?= $cardLabel($m) ?><?php if ($m['exp_month'] && $m['exp_year']): ?> <span class="text-xs text-muted">· vence <?= str_pad((string) $m['exp_month'], 2, '0', STR_PAD_LEFT) ?>/<?= (int) $m['exp_year'] ?></span><?php endif; ?></span>
                        <form action="<?= site_url('cuenta/plan/tarjeta/' . (int) $m['id'] . '/eliminar') ?>" method="post" x-data="confirmForm('¿Quitar esta tarjeta? Si es la de tu renovación automática, se desactivará.')" @submit="submit($event)"><?= csrf_field() ?><button class="rounded-lg px-2 py-1.5 text-xs font-semibold text-danger hover:underline">Quitar</button></form></li>
                <?php endforeach; ?>
            </ul>
            <p class="mt-2 text-xs text-muted">Guardamos solo un código seguro que entrega el proveedor de pago, nunca el número de tu tarjeta.</p>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="card mt-6 p-6" aria-labelledby="benef">
    <h2 id="benef" class="mb-4 text-base font-bold">Beneficios de tu plan</h2>
    <div class="grid gap-x-8 gap-y-6 sm:grid-cols-2 lg:grid-cols-3">
        <?php foreach ($groups as $group => $defs): ?>
            <div><h3 class="mb-2 text-xs font-bold uppercase tracking-wide text-muted"><?= esc($group) ?></h3>
                <ul class="space-y-1.5 text-sm"><?php foreach ($defs as $key => $def): $v = $features[$key] ?? 0; $on = ($def['type'] ?? 'int') === 'bool' ? (bool) $v : true; ?>
                    <li class="flex items-start justify-between gap-3"><span class="<?= $on ? '' : 'text-muted line-through' ?>"><?= esc($def['label']) ?></span><span class="shrink-0 font-semibold <?= $on ? '' : 'text-muted' ?>"><?= esc($fmt($key, $v, $def)) ?></span></li>
                <?php endforeach; ?></ul></div>
        <?php endforeach; ?>
    </div>
</section>

<section class="mt-6" aria-labelledby="pagos">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h2 id="pagos" class="text-base font-bold">Historial de pagos</h2><a href="<?= site_url('cuenta/facturacion') ?>" class="inline-block py-1.5 text-sm font-semibold text-brand-ink hover:underline"><?= icon('file-invoice') ?> Boletas y facturas</a></div>
    <?php if ($payments === []): ?>
        <?= component('empty_state', ['title' => 'Sin pagos todavía', 'text' => 'Cuando contrates un plan o compres créditos, verás aquí tus comprobantes.', 'icon' => 'receipt']) ?>
    <?php else: ?>
        <div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
            <thead><tr><th>Fecha</th><th>Concepto</th><th>Monto</th><th>Estado</th><th>Comprobante</th></tr></thead>
            <tbody><?php foreach ($payments as $p): if (! empty($p->metadata['card_update'])) { continue; }   // registrar una tarjeta no es un pago
                [$sl, $sc] = $statusLabels[$p->status] ?? [$p->status, 'badge-neutral']; ?>
                <tr><td class="whitespace-nowrap"><?= esc(date_es((string) $p->created_at)) ?></td>
                    <td><?= esc($purposeLabels[$p->purpose] ?? $p->purpose) ?><?php if (! empty($p->metadata['label'])): ?><br><span class="text-xs text-muted"><?= esc($p->metadata['label']) ?></span><?php endif; ?></td>
                    <td class="whitespace-nowrap font-semibold"><?= esc(money((float) $p->amount, $p->currency)) ?></td>
                    <td><span class="<?= $sc ?>"><?= esc($sl) ?></span></td>
                    <td class="text-xs text-muted"><?= esc(substr((string) $p->transaction_id, 0, 12)) ?>…</td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>
<?= $this->endSection() ?>
