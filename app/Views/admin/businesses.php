<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php $statusBadge = ['active' => ['Activa', 'badge-success'], 'pending' => ['Pendiente', 'badge-warning'], 'suspended' => ['Suspendida', 'badge-danger']]; ?>
<?= component('page_header', ['title' => 'Empresas', 'subtitle' => number_es($total) . ' resultados']) ?>
<form method="get" class="card mb-5 grid gap-3 p-4 sm:grid-cols-[1fr_12rem_auto]">
    <div><label class="sr-only" for="q">Buscar</label><input id="q" name="q" type="search" class="input" value="<?= esc($q, 'attr') ?>" placeholder="Nombre comercial, razón social o correo"></div>
    <div><label class="sr-only" for="estado">Estado</label><select id="estado" name="estado" class="select"><option value="">Todos</option><?php foreach ($statusBadge as $k => [$l]): ?><option value="<?= $k ?>" <?= selected($k, $status) ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <button class="btn-primary"><?= icon('magnifying-glass') ?>Filtrar</button>
</form>
<?php if ($rows === []): ?><?= component('empty_state', ['title' => 'Sin empresas', 'text' => 'Aún no hay perfiles de empresa con estos filtros.', 'icon' => 'building']) ?>
<?php else: ?>
<div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
    <thead><tr><th>Empresa</th><th>Responsable</th><th>Estado</th><th class="text-right">Publicaciones</th><th class="text-right">Sucursales</th><th>Alta</th><th><span class="sr-only">Acciones</span></th></tr></thead>
    <tbody><?php foreach ($rows as $b): [$sl, $sc] = $statusBadge[$b['status']] ?? [$b['status'], 'badge-neutral']; ?>
        <tr>
            <td class="max-w-xs"><p class="truncate font-semibold"><?= esc($b['trade_name']) ?> <?php if ($b['is_real_estate']): ?><span class="badge-info ml-1">Inmobiliaria</span><?php endif; ?></p><p class="truncate text-xs text-muted"><?= esc((string) $b['legal_name']) ?><?= $b['has_rut'] ? ' · RUT registrado' : ' · sin RUT' ?></p></td>
            <td class="max-w-[12rem] truncate"><a class="hover:text-brand-ink" href="<?= site_url('admin/usuarios/' . (int) $b['user_id']) ?>"><?= esc($b['email']) ?></a></td>
            <td><span class="<?= $sc ?>"><?= $sl ?></span><?php if ($b['business_verified_at']): ?> <span class="badge-success ml-1"><?= icon('shield-check', 'text-[0.7em]') ?>Verificada</span><?php endif; ?></td>
            <td class="text-right tabular-nums"><?= (int) $b['listings_count'] ?></td><td class="text-right tabular-nums"><?= (int) $b['branches_count'] ?></td>
            <td class="whitespace-nowrap text-muted"><?= esc(date_es($b['created_at'])) ?></td>
            <td class="text-right"><a href="<?= site_url('empresas/' . $b['slug']) ?>" target="_blank" rel="noopener" class="btn-outline btn-sm">Ver perfil</a></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/empresas'), 'params' => $params]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
