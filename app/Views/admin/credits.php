<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
$pkgForm = static function (array $p, string $uid): string {
    $v = static fn (string $k, $d = '') => esc((string) ($p[$k] ?? $d), 'attr');
    ob_start(); ?>
    <form action="<?= site_url('admin/creditos/paquetes') ?>" method="post" class="grid gap-3 rounded-2xl bg-surface-2 p-4 sm:grid-cols-3 lg:grid-cols-6"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($p['id'] ?? 0) ?>">
        <div class="lg:col-span-2"><label class="label" for="pn_<?= $uid ?>">Nombre</label><input id="pn_<?= $uid ?>" name="name" class="input" maxlength="80" value="<?= $v('name') ?>" required></div>
        <div><label class="label" for="pc_<?= $uid ?>">Créditos</label><input id="pc_<?= $uid ?>" name="credits" type="number" min="1" class="input" value="<?= $v('credits') ?>" required></div>
        <div><label class="label" for="pb_<?= $uid ?>">Bono</label><input id="pb_<?= $uid ?>" name="bonus_credits" type="number" min="0" class="input" value="<?= $v('bonus_credits', 0) ?>"></div>
        <div><label class="label" for="pp_<?= $uid ?>">Precio (CLP)</label><input id="pp_<?= $uid ?>" name="price_clp" type="number" min="1" class="input" value="<?= $v('price_clp') ?>" required></div>
        <div><label class="label" for="po_<?= $uid ?>">Orden</label><input id="po_<?= $uid ?>" name="position" type="number" min="0" class="input" value="<?= $v('position', 0) ?>"></div>
        <div class="sm:col-span-2 lg:col-span-3"><label class="label" for="pl_<?= $uid ?>">Etiqueta promocional</label><input id="pl_<?= $uid ?>" name="promo_label" class="input" maxlength="60" value="<?= $v('promo_label') ?>" placeholder="Ej: Más conveniente"></div>
        <div class="flex items-end justify-between gap-3 sm:col-span-3"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4 accent-brand" <?= ! isset($p['is_active']) || $p['is_active'] ? 'checked' : '' ?>> Activo</label><button class="btn-primary btn-sm">Guardar</button></div>
    </form>
    <?php return (string) ob_get_clean();
};
?>
<?= component('page_header', ['title' => 'Créditos y promociones', 'subtitle' => 'Paquetes que compran los usuarios y códigos promocionales.']) ?>

<div class="mb-6 grid gap-4 sm:grid-cols-3">
    <?= component('stat_card', ['label' => 'Créditos en circulación', 'value' => number_es($totals['circulating']), 'icon' => 'coins', 'hint' => number_es($totals['wallets']) . ' billeteras']) ?>
    <?= component('stat_card', ['label' => 'Créditos usados (30 días)', 'value' => number_es($spent30), 'icon' => 'fire']) ?>
    <?= component('stat_card', ['label' => 'Costo por día de promoción', 'value' => (int) $costs['featured'] . ' / ' . (int) $costs['promoted'] . ' / ' . (int) $costs['sponsored'], 'icon' => 'tags', 'hint' => 'Destacada / Promocionada / Patrocinada (se edita en Configuración)']) ?>
</div>

<section class="mb-10" x-data="{ add: false }" aria-labelledby="paq">
    <div class="mb-3 flex items-center justify-between"><h2 id="paq" class="text-lg font-bold">Paquetes de créditos</h2><button type="button" class="btn-outline btn-sm" @click="add = !add"><?= icon('plus') ?>Nuevo paquete</button></div>
    <div x-cloak x-show="add" x-transition class="mb-4"><?= $pkgForm([], 'new') ?></div>
    <div class="space-y-3"><?php foreach ($packages as $p): ?>
        <article class="card p-4" x-data="{ edit: false }"><div class="flex flex-wrap items-center gap-3 text-sm">
            <span class="flex size-10 items-center justify-center rounded-xl <?= $p['is_active'] ? 'bg-brand-soft text-brand-ink' : 'bg-surface-2 text-muted' ?>"><?= icon('coins') ?></span>
            <div class="min-w-0 flex-1"><p class="font-bold"><?= esc($p['name']) ?> <?php if (! $p['is_active']): ?><span class="badge-neutral ml-1">Inactivo</span><?php endif; ?><?php if ($p['promo_label']): ?><span class="badge-brand ml-1"><?= esc($p['promo_label']) ?></span><?php endif; ?></p>
                <p class="text-xs text-muted"><?= number_es($p['credits']) ?> + <?= number_es($p['bonus_credits']) ?> de regalo · <?= esc(money((int) $p['price_clp'])) ?></p></div>
            <button type="button" class="btn-icon" @click="edit = !edit" aria-label="Editar paquete"><?= icon('pen') ?></button></div>
            <div class="mt-3" x-cloak x-show="edit" x-transition><?= $pkgForm($p, (string) $p['id']) ?></div></article>
    <?php endforeach; ?></div>
</section>

<section id="promos" aria-labelledby="pro" x-data="{ add: false }">
    <div class="mb-3 flex items-center justify-between"><h2 id="pro" class="text-lg font-bold">Códigos promocionales</h2><button type="button" class="btn-outline btn-sm" @click="add = !add"><?= icon('plus') ?>Nuevo código</button></div>
    <form x-cloak x-show="add" x-transition action="<?= site_url('admin/creditos/promos') ?>" method="post" class="mb-4 grid gap-3 rounded-2xl bg-surface-2 p-4 sm:grid-cols-3 lg:grid-cols-6"><?= csrf_field() ?>
        <div class="lg:col-span-2"><label class="label" for="nc">Código</label><input id="nc" name="code" class="input uppercase" maxlength="40" required></div>
        <div><label class="label" for="ncr">Créditos</label><input id="ncr" name="credits" type="number" min="1" class="input" required></div>
        <div><label class="label" for="nmu">Usos máx.</label><input id="nmu" name="max_uses" type="number" min="1" class="input" placeholder="Ilimitado"></div>
        <div><label class="label" for="nsa">Desde</label><input id="nsa" name="starts_at" type="date" class="input"></div>
        <div><label class="label" for="nea">Hasta</label><input id="nea" name="ends_at" type="date" class="input"></div>
        <div class="sm:col-span-2 lg:col-span-4"><label class="label" for="nd">Descripción</label><input id="nd" name="description" class="input" maxlength="190"></div>
        <div class="flex items-end justify-between gap-3 sm:col-span-1 lg:col-span-2"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4 accent-brand" checked> Activo</label><button class="btn-primary btn-sm">Crear</button></div>
    </form>
    <?php if ($promos === []): ?><p class="rounded-2xl border border-dashed border-line-strong p-6 text-center text-sm text-muted">Aún no hay códigos.</p><?php else: ?>
        <div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table"><thead><tr><th>Código</th><th class="text-right">Créditos</th><th class="text-right">Usos</th><th>Vigencia</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
            <tbody><?php foreach ($promos as $c): $over = $c['max_uses'] !== null && (int) $c['used_count'] >= (int) $c['max_uses']; $expired = $c['ends_at'] && strtotime($c['ends_at']) < time(); ?>
                <tr x-data="{ edit: false }"><td><span class="font-mono font-bold"><?= esc($c['code']) ?></span><span class="block text-xs text-muted"><?= esc((string) $c['description']) ?></span></td>
                    <td class="text-right tabular-nums"><?= number_es($c['credits']) ?></td><td class="text-right tabular-nums"><?= (int) $c['used_count'] ?><?= $c['max_uses'] !== null ? ' / ' . (int) $c['max_uses'] : '' ?></td>
                    <td class="whitespace-nowrap text-xs text-muted"><?= $c['starts_at'] ? esc(date_es($c['starts_at'])) : '—' ?> → <?= $c['ends_at'] ? esc(date_es($c['ends_at'])) : '—' ?></td>
                    <td><span class="<?= ! $c['is_active'] || $over || $expired ? 'badge-neutral' : 'badge-success' ?>"><?= ! $c['is_active'] ? 'Inactivo' : ($over ? 'Agotado' : ($expired ? 'Vencido' : 'Vigente')) ?></span></td>
                    <td class="text-right">
                        <form action="<?= site_url('admin/creditos/promos') ?>" method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="code" value="<?= esc($c['code'], 'attr') ?>"><input type="hidden" name="credits" value="<?= (int) $c['credits'] ?>"><input type="hidden" name="description" value="<?= esc((string) $c['description'], 'attr') ?>"><input type="hidden" name="max_uses" value="<?= esc((string) $c['max_uses'], 'attr') ?>"><input type="hidden" name="starts_at" value="<?= esc($c['starts_at'] ? substr($c['starts_at'], 0, 10) : '', 'attr') ?>"><input type="hidden" name="ends_at" value="<?= esc($c['ends_at'] ? substr($c['ends_at'], 0, 10) : '', 'attr') ?>"><?php if (! $c['is_active']): ?><input type="hidden" name="is_active" value="1"><?php endif; ?>
                            <button class="btn-ghost btn-sm"><?= $c['is_active'] ? 'Desactivar' : 'Activar' ?></button></form></td></tr>
            <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
</section>
<?= $this->endSection() ?>
