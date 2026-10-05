<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?= component('page_header', ['title' => 'Destacar publicación', 'subtitle' => (string) $listing->title, 'breadcrumb' => [['label' => 'Mis publicaciones', 'url' => site_url('cuenta/publicaciones')], ['label' => 'Destacar']]]) ?>

<?php if (! $listing->isPublished()): ?>
    <?= component('error_state', ['title' => 'La publicación no está activa', 'text' => 'Solo se pueden promocionar publicaciones publicadas.', 'actionHref' => site_url('cuenta/publicaciones'), 'actionLabel' => 'Volver']) ?>
<?php else: ?>
    <div class="mb-6 flex flex-col gap-3 rounded-2xl border border-line bg-surface p-5 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm"><?= icon('coins', 'mr-1 text-brand-ink') ?>Tu saldo: <strong class="text-xl"><?= (int) $balance ?></strong> créditos<?= $discount > 0 ? ' · <span class="text-success">' . $discount . '% de descuento por tu plan</span>' : '' ?></p>
        <a href="<?= site_url('cuenta/creditos') ?>" class="btn-outline btn-sm"><?= icon('plus') ?>Comprar créditos</a>
    </div>

    <?php if (! $gate->allowed && ! $listing->hasPromotion()): ?><p class="mb-4 rounded-xl bg-warning-soft p-3 text-sm text-warning"><?= icon('triangle-exclamation') ?> <?= esc($gate->reason) ?> <a class="font-semibold underline" href="<?= site_url('planes') ?>">Mejorar plan</a></p><?php endif; ?>

    <form action="<?= site_url('cuenta/publicaciones/' . $listing->id . '/destacar') ?>" method="post" x-data="{ kind: 'featured', days: <?= (int) $durations[1] ?>, quotes: <?= json_attr($quotes) ?>, get cost() { return this.quotes[this.kind][this.days].cost }, get base() { return this.quotes[this.kind][this.days].base }, balance: <?= (int) $balance ?> }" class="space-y-6"><?= csrf_field() ?>
        <fieldset>
            <legend class="label">Tipo de promoción</legend>
            <div class="grid gap-3 md:grid-cols-3">
                <?php foreach ($kinds as $k => $def): ?>
                    <label class="choice !p-5"><input type="radio" name="kind" value="<?= $k ?>" x-model="kind" class="mt-1">
                        <span><span class="block font-extrabold"><?= icon($def['icon'], 'mr-1.5 text-brand-ink') ?><?= esc($def['label']) ?></span><span class="mt-1 block text-sm text-muted"><?= esc($def['help']) ?></span><?php if ($k === 'sponsored'): ?><span class="mt-1 block text-xs text-muted">Siempre se muestra etiquetada como «Patrocinada».</span><?php endif; ?></span></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <fieldset>
            <legend class="label">Duración</legend>
            <div class="flex flex-wrap gap-2"><?php foreach ($durations as $d): ?><label class="chip has-[:checked]:!border-brand has-[:checked]:!bg-brand-soft has-[:checked]:font-bold"><input type="radio" name="days" value="<?= $d ?>" x-model.number="days" class="sr-only"><?= $d ?> días</label><?php endforeach; ?></div>
        </fieldset>
        <div class="flex flex-col gap-4 rounded-2xl bg-surface-2 p-5 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm">Costo: <strong class="text-2xl" x-text="cost"></strong> créditos <span class="text-muted" x-show="base !== cost" x-cloak>(antes <s x-text="base"></s>)</span></p>
            <button class="btn-primary btn-lg" :disabled="cost > balance"><?= icon('rocket') ?>Promocionar ahora</button>
        </div>
        <p class="text-sm text-danger" x-show="cost > balance" x-cloak>No tienes créditos suficientes. <a class="font-semibold underline" href="<?= site_url('cuenta/creditos') ?>">Compra más créditos</a>.</p>
    </form>

    <?php if ($history !== []): ?>
        <section class="card mt-8 p-6"><h2 class="mb-3 text-base font-bold">Historial de esta publicación</h2>
            <ul class="divide-y divide-line text-sm"><?php foreach ($history as $h): ?><li class="flex flex-wrap items-center justify-between gap-2 py-2.5"><span><strong><?= esc($kinds[$h['kind']]['label'] ?? $h['kind']) ?></strong> · <?= esc(date_es($h['starts_at'])) ?> → <?= esc(date_es($h['ends_at'])) ?></span><span class="text-muted"><?= (int) $h['credits_spent'] ?> créditos · <?= esc($h['status']) ?></span></li><?php endforeach; ?></ul></section>
    <?php endif; ?>
<?php endif; ?>
<?= $this->endSection() ?>
