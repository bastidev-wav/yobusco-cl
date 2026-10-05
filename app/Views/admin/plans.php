<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
$groups = [];
foreach ($definitions as $key => $def) {
    $groups[$def['group']][$key] = $def;
}
?>
<?= component('page_header', ['title' => 'Planes', 'subtitle' => 'Precios, visibilidad y beneficios de cada plan. Usa -1 para “ilimitado”. Los cambios aplican de inmediato a todos los usuarios del plan.']) ?>

<div class="space-y-6">
    <?php foreach ($plans as $plan): $f = $features[$plan->id]; $free = $plan->code === 'free'; ?>
        <article id="plan-<?= $plan->id ?>" class="card p-6" x-data="{ open: false }">
            <div class="flex flex-wrap items-center gap-3">
                <div class="min-w-0 flex-1"><h2 class="flex flex-wrap items-center gap-2 text-lg font-extrabold"><?= esc($plan->name) ?> <span class="badge-neutral"><?= esc($plan->code) ?></span><?php if ($plan->is_popular): ?><span class="badge-brand">Más popular</span><?php endif; ?><?php if (! $plan->is_active): ?><span class="badge-danger">Inactivo</span><?php elseif (! $plan->is_public): ?><span class="badge-warning">Oculto</span><?php endif; ?></h2>
                    <p class="text-sm text-muted"><?= $plan->is_custom_price ? 'Precio a medida' : ($plan->price_monthly > 0 ? esc(money($plan->price_monthly)) . ' / mes' : 'Gratis') ?> · <?= number_es($subs[$plan->id] ?? 0) ?> suscriptores activos</p></div>
                <button type="button" class="btn-outline btn-sm" @click="open = !open" :aria-expanded="open"><?= icon('pen') ?>Editar</button>
            </div>

            <form x-cloak x-show="open" x-transition action="<?= site_url('admin/planes/' . $plan->id) ?>" method="post" class="mt-6 space-y-6 border-t border-line pt-6"><?= csrf_field() ?>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="lg:col-span-2"><label class="label" for="pn_<?= $plan->id ?>">Nombre</label><input id="pn_<?= $plan->id ?>" name="name" class="input" maxlength="80" value="<?= esc($plan->name, 'attr') ?>" required></div>
                    <div><label class="label" for="pm_<?= $plan->id ?>">Precio mensual (CLP)</label><input id="pm_<?= $plan->id ?>" name="price_monthly" type="number" min="0" class="input" value="<?= (int) $plan->price_monthly ?>" <?= $free ? 'readonly' : '' ?> required></div>
                    <div><label class="label" for="py_<?= $plan->id ?>">Precio anual (CLP)</label><input id="py_<?= $plan->id ?>" name="price_yearly" type="number" min="0" class="input" value="<?= $plan->price_yearly !== null ? (int) $plan->price_yearly : '' ?>" <?= $free ? 'readonly' : '' ?> placeholder="Opcional"></div>
                    <div class="lg:col-span-2"><label class="label" for="pt_<?= $plan->id ?>">Frase corta</label><input id="pt_<?= $plan->id ?>" name="tagline" class="input" maxlength="160" value="<?= esc((string) $plan->tagline, 'attr') ?>"></div>
                    <div><label class="label" for="pa_<?= $plan->id ?>">Dirigido a</label><select id="pa_<?= $plan->id ?>" name="audience" class="select"><?php foreach (['all' => 'Todos', 'professional' => 'Profesionales', 'business' => 'Empresas'] as $k => $l): ?><option value="<?= $k ?>" <?= selected($k, $plan->audience) ?>><?= $l ?></option><?php endforeach; ?></select></div>
                    <div><label class="label" for="pp_<?= $plan->id ?>">Orden</label><input id="pp_<?= $plan->id ?>" name="position" type="number" min="0" class="input" value="<?= (int) $plan->position ?>"></div>
                    <div class="sm:col-span-2 lg:col-span-4"><label class="label" for="pd_<?= $plan->id ?>">Descripción</label><textarea id="pd_<?= $plan->id ?>" name="description" rows="2" maxlength="2000" class="textarea"><?= esc((string) $plan->description) ?></textarea></div>
                </div>
                <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
                    <label class="flex items-center gap-2"><input type="checkbox" name="is_popular" value="1" class="size-4 accent-brand" <?= $plan->is_popular ? 'checked' : '' ?>> Marcar como “Más popular”</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="is_custom_price" value="1" class="size-4 accent-brand" <?= $plan->is_custom_price ? 'checked' : '' ?>> Precio a medida (contactar)</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="is_public" value="1" class="size-4 accent-brand" <?= $plan->is_public ? 'checked' : '' ?> <?= $free ? 'disabled' : '' ?>> Visible en /planes</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" class="size-4 accent-brand" <?= $plan->is_active ? 'checked' : '' ?> <?= $free ? 'disabled' : '' ?>> Activo</label>
                </div>
                <?php if ($free): ?><p class="text-xs text-muted">El plan gratuito es el respaldo de todos los usuarios: su precio es $0 y no puede ocultarse ni desactivarse.</p><?php endif; ?>

                <div class="grid gap-x-8 gap-y-6 md:grid-cols-2 xl:grid-cols-3">
                    <?php foreach ($groups as $group => $defs): ?>
                        <fieldset><legend class="mb-2 text-xs font-bold uppercase tracking-wide text-muted"><?= esc($group) ?></legend>
                            <div class="space-y-3"><?php foreach ($defs as $key => $def): $id = 'f_' . $plan->id . '_' . $key; $v = $f[$key] ?? 0; ?>
                                <?php if ($def['type'] === 'bool'): ?>
                                    <label class="flex items-center justify-between gap-3 text-sm" for="<?= $id ?>"><span><?= esc($def['label']) ?></span><input id="<?= $id ?>" type="checkbox" name="features[<?= $key ?>]" value="1" class="size-4 accent-brand" <?= $v ? 'checked' : '' ?>></label>
                                <?php elseif (isset($def['options'])): ?>
                                    <div class="flex items-center justify-between gap-3 text-sm"><label for="<?= $id ?>"><?= esc($def['label']) ?></label><select id="<?= $id ?>" name="features[<?= $key ?>]" class="select !w-40"><?php foreach ($def['options'] as $ov => $ol): ?><option value="<?= $ov ?>" <?= selected($ov, $v) ?>><?= esc($ol) ?></option><?php endforeach; ?></select></div>
                                <?php else: ?>
                                    <div class="flex items-center justify-between gap-3 text-sm"><label for="<?= $id ?>"><?= esc($def['label']) ?><?php if (! empty($def['help'])): ?> <span class="block text-xs text-muted"><?= esc($def['help']) ?></span><?php endif; ?></label><input id="<?= $id ?>" type="number" min="-1" name="features[<?= $key ?>]" class="input !w-28 text-right" value="<?= (int) $v ?>"></div>
                                <?php endif; ?>
                            <?php endforeach; ?></div></fieldset>
                    <?php endforeach; ?>
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4"><button type="button" class="btn-ghost" @click="open = false">Cancelar</button><button class="btn-primary"><?= icon('floppy-disk') ?>Guardar plan</button></div>
            </form>
        </article>
    <?php endforeach; ?>
</div>
<?= $this->endSection() ?>
