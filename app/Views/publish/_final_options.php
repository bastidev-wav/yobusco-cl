<?php
/**
 * Opciones del paso final: teléfono visible, plan/cupo y aceptación de políticas.
 * @var \App\Entities\Listing $listing @var \App\Entities\User $user @var \App\Services\GateResult $gate @var bool $withContact
 */
?>
<div class="space-y-5">
    <?php if (! empty($withContact)): ?>
        <input type="hidden" name="_contact" value="1">
        <div class="rounded-2xl border border-line p-5">
            <p class="mb-3 text-sm font-bold"><?= icon('address-book', 'mr-1 text-brand-ink') ?>Contacto</p>
            <p class="mb-3 text-sm text-muted">Por defecto te contactan por el chat de YoBusco y <strong>no se muestra tu teléfono</strong>. Puedes decidir mostrarlo en esta publicación.</p>
            <label class="flex items-start gap-3 text-sm <?= $user->isPhoneVerified() ? '' : 'opacity-60' ?>">
                <input type="checkbox" name="show_phone" value="1" class="mt-1" <?= $listing->raw('show_phone') ? 'checked' : '' ?> <?= $user->isPhoneVerified() ? '' : 'disabled' ?>>
                <span>Mostrar mi teléfono a usuarios con sesión iniciada<?= $user->isPhoneVerified() ? '' : ' <span class="block text-xs text-muted">Verifica tu teléfono en <a class="font-semibold text-brand-ink underline" href="' . site_url('cuenta/verificacion') . '" target="_blank">Verificaciones</a> para habilitar esta opción.</span>' ?></span>
            </label>
            <?php if ($e = field_error('show_phone')): ?><p class="field-error"><?= esc($e) ?></p><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($gate->limit !== null || ! $gate->allowed): ?>
        <div class="rounded-2xl border <?= $gate->allowed ? 'border-line' : 'border-danger/40 bg-danger-soft' ?> p-4 text-sm">
            <?php if ($gate->allowed): ?>
                <p><?= icon('circle-info', 'mr-1 text-info') ?>Esta publicación usará 1 de tus <strong><?= (int) $gate->limit ?></strong> publicaciones activas (te quedan <strong><?= (int) $gate->remaining() ?></strong> después de publicar).</p>
            <?php else: ?>
                <p class="font-bold text-danger"><?= icon('triangle-exclamation') ?> <?= esc($gate->reason) ?></p>
                <a href="<?= site_url('planes') ?>" class="btn-primary btn-sm mt-3">Mejorar mi plan</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php
    // Destacar al publicar: disponible en TODOS los planes (se paga con créditos; el plan solo da descuento y cupos).
    $promos    = service('promotions');
    $featGate  = service('featureGate')->canFeatureListing($user->id, $listing->id);
    $balance   = service('credits')->balance($user->id);
    $durations = config(\Config\Features::class)->promotionDurations;
    $quotes    = [];
    foreach (array_keys(\App\Services\PromotionService::KINDS) as $k) {
        foreach ($durations as $d) {
            $quotes[$k][$d] = $promos->quote($user->id, $k, $d)['cost'];
        }
    }
    $promoKind = old('promo_kind', 'none');
    $promoDays = (int) old('promo_days', $durations[1] ?? $durations[0]);
    ?>
    <section class="rounded-2xl border border-line p-5" x-data="{ kind: '<?= esc($promoKind, 'js') ?>', days: <?= $promoDays ?>, balance: <?= (int) $balance ?>, quotes: <?= json_attr($quotes) ?>, get cost() { return this.kind === 'none' ? 0 : this.quotes[this.kind][this.days]; } }" aria-labelledby="destacar-titulo">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <p id="destacar-titulo" class="text-sm font-bold"><?= icon('star', 'mr-1 text-brand-ink') ?>Destaca tu publicación <span class="font-normal text-muted">(opcional)</span></p>
            <span class="text-xs text-muted"><?= icon('coins', 'mr-1') ?>Tus créditos: <strong class="text-fg"><?= (int) $balance ?></strong></span>
        </div>
        <p class="mb-4 text-sm text-muted">Aparece más arriba y con insignia para recibir más contactos. Se paga con créditos, sin suscripción, y funciona en cualquier plan.</p>

        <?php if (! $featGate->allowed): ?>
            <p class="rounded-xl bg-warning-soft p-3 text-sm text-warning"><?= icon('triangle-exclamation') ?> <?= esc($featGate->reason) ?> <a class="font-semibold underline" href="<?= site_url('planes') ?>" target="_blank" rel="noopener">Ver planes</a></p>
        <?php else: ?>
            <div class="grid gap-2 sm:grid-cols-2">
                <label class="choice !p-3"><input type="radio" name="promo_kind" value="none" x-model="kind" class="mt-1"><span class="text-sm font-bold">Publicar sin destacar</span></label>
                <?php foreach (\App\Services\PromotionService::KINDS as $k => $def): ?>
                    <label class="choice !p-3"><input type="radio" name="promo_kind" value="<?= $k ?>" x-model="kind" class="mt-1">
                        <span class="text-sm"><span class="block font-bold"><?= icon($def['icon'], 'mr-1 text-brand-ink') ?><?= esc($def['label']) ?></span><span class="block text-xs text-muted"><?= esc($def['help']) ?></span></span></label>
                <?php endforeach; ?>
            </div>

            <div x-cloak x-show="kind !== 'none'" x-transition class="mt-4 space-y-3">
                <fieldset><legend class="label">Duración</legend>
                    <div class="flex flex-wrap gap-2"><?php foreach ($durations as $d): ?><label class="chip has-[:checked]:!border-brand has-[:checked]:!bg-brand-soft has-[:checked]:font-bold"><input type="radio" name="promo_days" value="<?= $d ?>" x-model.number="days" class="sr-only"><?= $d ?> días</label><?php endforeach; ?></div></fieldset>
                <p class="rounded-xl bg-surface-2 p-3 text-sm">Costo: <strong class="text-lg" x-text="cost"></strong> créditos<span class="text-muted"> · se descuenta al publicar</span></p>
                <p class="text-sm text-warning" x-show="cost > balance"><?= icon('circle-info') ?> Te faltan <strong x-text="cost - balance"></strong> créditos. Puedes <a class="font-semibold underline" href="<?= site_url('cuenta/creditos') ?>" target="_blank" rel="noopener">comprarlos</a> ahora (se abre en otra pestaña) o publicar igual y destacar después.</p>
            </div>
        <?php endif; ?>
    </section>
    <label class="flex items-start gap-3 text-sm">
        <input type="checkbox" name="accept_policies" value="1" class="mt-1" required>
        <span>Declaro que la información es verdadera y que cumple las <a class="font-semibold text-brand-ink underline" href="<?= site_url('politicas-publicacion') ?>" target="_blank">políticas de publicación</a>.</span>
    </label>
    <?php if ($e = field_error('accept_policies')): ?><p class="field-error"><?= esc($e) ?></p><?php endif; ?>

    <div class="flex items-start gap-3 rounded-2xl bg-surface-2 p-4 text-sm text-muted"><?= icon('shield-halved', 'mt-0.5 text-brand-ink') ?><p>Revisaremos tu texto y tus fotos automáticamente. Si todo está bien se publica al instante; si algo requiere revisión, un moderador la aprobará pronto. Nunca borramos contenido de forma irreversible y puedes apelar.</p></div>
</div>
