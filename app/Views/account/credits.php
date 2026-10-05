<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
$typeLabels = ['purchase' => ['Compra', 'badge-success'], 'spend' => ['Uso', 'badge-neutral'], 'bonus' => ['Bonificación', 'badge-info'], 'refund' => ['Devolución', 'badge-info'], 'promo' => ['Código promo', 'badge-brand'], 'adjustment' => ['Ajuste', 'badge-neutral'], 'monthly_grant' => ['Plan mensual', 'badge-brand']];
$costLabels = ['featured' => 'Destacada', 'promoted' => 'Promocionada', 'sponsored' => 'Patrocinada'];
?>
<?= component('page_header', ['title' => 'Créditos', 'subtitle' => 'Úsalos para destacar tus publicaciones y ganar visibilidad.']) ?>

<div class="grid gap-6 lg:grid-cols-3">
    <section class="card flex flex-col justify-between bg-gradient-to-br from-brand-soft to-surface p-6">
        <div><p class="text-xs font-bold uppercase tracking-wide text-muted">Tu saldo</p><p class="mt-1 text-5xl font-extrabold tabular-nums"><?= number_es($balance) ?></p><p class="text-sm text-muted">créditos disponibles</p></div>
        <?php if ($discount > 0): ?><p class="mt-4 rounded-xl bg-success-soft p-3 text-xs font-semibold text-success"><?= icon('tags') ?> Tu plan te da <?= (int) $discount ?>% de descuento en promociones.</p><?php endif; ?>
    </section>

    <section class="card p-6">
        <h2 class="text-base font-bold">¿Cuánto cuesta destacar?</h2>
        <p class="mt-1 text-xs text-muted">Créditos por día de promoción.</p>
        <ul class="mt-3 space-y-2 text-sm"><?php foreach ($costs as $kind => $cost): ?><li class="flex items-center justify-between rounded-xl bg-surface-2 px-3 py-2"><span class="font-semibold"><?= esc($costLabels[$kind] ?? $kind) ?></span><span><strong><?= (int) $cost ?></strong> <span class="text-muted">créditos / día</span></span></li><?php endforeach; ?></ul>
    </section>

    <section class="card p-6">
        <h2 class="text-base font-bold">Código promocional</h2>
        <form action="<?= site_url('cuenta/creditos/promo') ?>" method="post" class="mt-3 space-y-3"><?= csrf_field() ?>
            <label class="sr-only" for="promo">Código</label><input id="promo" name="code" class="input uppercase" placeholder="TU-CODIGO" maxlength="40" autocomplete="off" required>
            <button class="btn-outline w-full"><?= icon('ticket') ?>Canjear código</button>
        </form>
    </section>
</div>

<section class="mt-8" aria-labelledby="paquetes">
    <h2 id="paquetes" class="mb-3 text-lg font-bold">Comprar créditos</h2>
    <?php if (! $paymentsAvailable): ?><p class="mb-4 rounded-2xl bg-warning-soft p-4 text-sm text-warning"><?= icon('triangle-exclamation') ?> Los pagos no están disponibles en este momento. Inténtalo más tarde.</p><?php endif; ?>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <?php foreach ($packages as $pk): $total = (int) $pk['credits'] + (int) $pk['bonus_credits']; ?>
            <article class="card relative flex flex-col p-5">
                <?php if (! empty($pk['promo_label'])): ?><span class="badge-brand absolute right-4 top-4"><?= esc($pk['promo_label']) ?></span><?php endif; ?>
                <h3 class="font-bold"><?= esc($pk['name']) ?></h3>
                <p class="mt-3 text-3xl font-extrabold tabular-nums"><?= number_es($total) ?> <span class="text-sm font-semibold text-muted">créditos</span></p>
                <?php if ((int) $pk['bonus_credits'] > 0): ?><p class="text-xs font-semibold text-success">Incluye <?= (int) $pk['bonus_credits'] ?> de regalo</p><?php else: ?><p class="text-xs text-transparent" aria-hidden="true">.</p><?php endif; ?>
                <p class="mt-4 text-xl font-bold"><?= esc(money((int) $pk['price_clp'])) ?></p>
                <p class="text-xs text-muted">$<?= number_es((int) round($pk['price_clp'] / max($total, 1))) ?> por crédito</p>
                <form action="<?= site_url('cuenta/creditos/comprar/' . (int) $pk['id']) ?>" method="post" class="mt-auto pt-5"><?= csrf_field() ?><button class="btn-primary w-full" <?= $paymentsAvailable ? '' : 'disabled' ?>><?= icon('cart-shopping') ?>Comprar</button></form>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="mt-10" aria-labelledby="mov">
    <h2 id="mov" class="mb-3 text-lg font-bold">Movimientos</h2>
    <?php if ($history === []): ?>
        <?= component('empty_state', ['title' => 'Aún no tienes movimientos', 'text' => 'Aquí verás compras, bonificaciones y el uso de créditos.', 'icon' => 'coins']) ?>
    <?php else: ?>
        <div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
            <thead><tr><th>Fecha</th><th>Tipo</th><th>Detalle</th><th class="text-right">Créditos</th><th class="text-right">Saldo</th></tr></thead>
            <tbody><?php foreach ($history as $h): [$tl, $tc] = $typeLabels[$h['type']] ?? [$h['type'], 'badge-neutral']; $amt = (int) $h['amount']; ?>
                <tr><td class="whitespace-nowrap"><?= esc(date_es($h['created_at'])) ?></td><td><span class="<?= $tc ?>"><?= esc($tl) ?></span></td><td><?= esc($h['description']) ?></td>
                    <td class="text-right font-bold tabular-nums <?= $amt >= 0 ? 'text-success' : 'text-danger' ?>"><?= $amt >= 0 ? '+' : '' ?><?= number_es($amt) ?></td><td class="text-right tabular-nums text-muted"><?= number_es((int) $h['balance_after']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>
<?= $this->endSection() ?>
