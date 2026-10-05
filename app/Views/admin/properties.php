<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php $opLabel = ['sale' => 'Venta', 'rent' => 'Arriendo']; ?>
<?= component('page_header', ['title' => 'Propiedades', 'subtitle' => number_es($total) . ' resultados']) ?>

<div class="mb-6 grid gap-4 sm:grid-cols-2">
    <?php foreach ($opLabel as $k => $label): $s = $summary[$k] ?? ['total' => 0, 'active' => 0, 'avg_price' => 0]; ?>
        <?= component('stat_card', ['label' => $label, 'value' => number_es($s['total']), 'icon' => $k === 'sale' ? 'house-circle-check' : 'key', 'hint' => number_es($s['active']) . ' activas · precio medio ' . ($s['avg_price'] ? money((float) $s['avg_price']) : '—')]) ?>
    <?php endforeach; ?>
</div>

<form method="get" class="card mb-5 grid gap-3 p-4 md:grid-cols-[1fr_9rem_10rem_12rem_auto]">
    <div><label class="sr-only" for="q">Buscar</label><input id="q" name="q" value="<?= esc($q, 'attr') ?>" type="search" class="input" placeholder="Título, ID o correo"></div>
    <div><label class="sr-only" for="operacion">Operación</label><select id="operacion" name="operacion" class="select"><option value="">Todas</option><?php foreach ($opLabel as $k => $l): ?><option value="<?= $k ?>" <?= selected($k, $op) ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div><label class="sr-only" for="estado">Estado</label><select id="estado" name="estado" class="select"><option value="">Todo estado</option><?php foreach (\App\Enums\ListingStatus::cases() as $s): ?><option value="<?= $s->value ?>" <?= selected($s->value, $status) ?>><?= esc($s->label()) ?></option><?php endforeach; ?></select></div>
    <div><label class="sr-only" for="region">Región</label><select id="region" name="region" class="select"><option value="">Todas las regiones</option><?php foreach ($regions as $r): ?><option value="<?= (int) $r['id'] ?>" <?= selected($r['id'], $region) ?>><?= esc($r['name']) ?></option><?php endforeach; ?></select></div>
    <button class="btn-primary"><?= icon('magnifying-glass') ?>Filtrar</button>
</form>

<?php if ($rows === []): ?><?= component('empty_state', ['title' => 'Sin propiedades', 'text' => 'No hay propiedades con estos filtros.', 'icon' => 'house']) ?>
<?php else: ?>
<div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
    <thead><tr><th>Propiedad</th><th>Operación</th><th>Características</th><th class="text-right">Precio</th><th>Estado</th><th class="text-right">Visitas / contactos</th><th><span class="sr-only">Acciones</span></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
        <tr>
            <td class="max-w-xs"><p class="truncate font-semibold"><?= esc($r['title'] ?: '(sin título)') ?></p><p class="truncate text-xs text-muted">#<?= (int) $r['id'] ?> · <?= esc((string) $r['property_type']) ?> · <?= esc((string) $r['commune']) ?> · <a class="underline" href="<?= site_url('admin/usuarios/' . (int) $r['user_id']) ?>"><?= esc($r['email']) ?></a></p></td>
            <td><span class="badge-brand"><?= $opLabel[$r['operation']] ?? $r['operation'] ?></span></td>
            <td class="whitespace-nowrap text-xs text-muted"><?= $r['bedrooms'] !== null ? (int) $r['bedrooms'] . ' dorm · ' : '' ?><?= $r['bathrooms'] !== null ? (int) $r['bathrooms'] . ' baños · ' : '' ?><?= $r['built_area'] ? rtrim(rtrim(number_format((float) $r['built_area'], 1, ',', '.'), '0'), ',') . ' m²' : '—' ?></td>
            <td class="whitespace-nowrap text-right font-semibold"><?= esc(money($r['price'], $r['currency'])) ?></td>
            <td><?= component('listing_status', ['status' => $r['status']]) ?></td>
            <td class="whitespace-nowrap text-right text-muted"><?= number_es($r['views_count']) ?> / <?= number_es($r['contacts_count']) ?></td>
            <td class="text-right"><a href="<?= site_url('admin/publicaciones/' . (int) $r['id']) ?>" class="btn-outline btn-sm">Revisar</a></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/propiedades'), 'params' => $params]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
