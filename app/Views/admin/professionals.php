<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?= component('page_header', ['title' => 'Profesionales', 'subtitle' => number_es($total) . ' resultados']) ?>
<form method="get" class="card mb-5 flex flex-col gap-3 p-4 sm:flex-row">
    <div class="flex-1"><label class="sr-only" for="q">Buscar</label><input id="q" name="q" type="search" class="input" value="<?= esc($q, 'attr') ?>" placeholder="Nombre, título profesional o correo"></div>
    <button class="btn-primary"><?= icon('magnifying-glass') ?>Buscar</button>
</form>
<?php if ($rows === []): ?><?= component('empty_state', ['title' => 'Sin profesionales', 'text' => 'Aún no hay perfiles profesionales.', 'icon' => 'user-tie']) ?>
<?php else: ?>
<div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
    <thead><tr><th>Profesional</th><th>Reputación</th><th>Directorio</th><th class="text-right">Operaciones</th><th class="text-right">Leads</th><th>Alta</th><th><span class="sr-only">Acciones</span></th></tr></thead>
    <tbody><?php foreach ($rows as $p): ?>
        <tr>
            <td class="max-w-xs"><a class="block truncate font-semibold hover:text-brand-ink" href="<?= site_url('admin/usuarios/' . (int) $p['user_id']) ?>"><?= esc($p['first_name'] . ' ' . $p['last_name']) ?></a><span class="block truncate text-xs text-muted"><?= esc((string) $p['headline']) ?></span></td>
            <td><?= $p['rating_count'] ? component('rating', ['value' => (float) $p['rating_avg'], 'count' => (int) $p['rating_count']]) : '<span class="text-xs text-muted">Sin reseñas</span>' ?></td>
            <td><span class="<?= $p['is_public'] ? 'badge-success' : 'badge-neutral' ?>"><?= $p['is_public'] ? 'Visible' : 'Oculto' ?></span><?php if ($p['identity_verified_at']): ?> <span class="badge-success ml-1"><?= icon('shield-check', 'text-[0.7em]') ?></span><?php endif; ?><?php if ($p['status'] !== 'active'): ?> <span class="badge-danger ml-1"><?= esc($p['status']) ?></span><?php endif; ?></td>
            <td class="text-right tabular-nums"><?= (int) $p['deals_completed'] ?></td><td class="text-right tabular-nums"><?= (int) $p['leads_count'] ?></td>
            <td class="whitespace-nowrap text-muted"><?= esc(date_es($p['created_at'])) ?></td>
            <td class="text-right"><a href="<?= site_url('profesionales/' . $p['slug']) ?>" target="_blank" rel="noopener" class="btn-outline btn-sm">Ver perfil</a></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/profesionales'), 'params' => $params]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
