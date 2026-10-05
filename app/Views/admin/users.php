<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php $statusBadge = ['active' => ['Activo', 'badge-success'], 'suspended' => ['Suspendido', 'badge-warning'], 'banned' => ['Bloqueado', 'badge-danger'], 'pending_deletion' => ['Eliminación pendiente', 'badge-warning'], 'deleted' => ['Eliminado', 'badge-neutral']]; ?>
<?= component('page_header', ['title' => 'Usuarios', 'subtitle' => number_es($total) . ' resultados']) ?>

<form method="get" class="card mb-5 grid gap-3 p-4 sm:grid-cols-[1fr_12rem_12rem_auto]">
    <div><label class="sr-only" for="q">Buscar</label><input id="q" name="q" value="<?= esc($q, 'attr') ?>" class="input" placeholder="Nombre, correo, teléfono, ID o UUID" type="search"></div>
    <div><label class="sr-only" for="rol">Rol</label><select id="rol" name="rol" class="select"><option value="">Todos los roles</option><?php foreach ($roles as $r): ?><option value="<?= esc($r['code'], 'attr') ?>" <?= selected($r['code'], $role) ?>><?= esc($r['name']) ?></option><?php endforeach; ?></select></div>
    <div><label class="sr-only" for="estado">Estado</label><select id="estado" name="estado" class="select"><option value="">Todos los estados</option><?php foreach ($statusBadge as $k => [$l]): ?><option value="<?= $k ?>" <?= selected($k, $status) ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <button class="btn-primary"><?= icon('magnifying-glass') ?>Filtrar</button>
</form>

<?php if ($rows === []): ?><?= component('empty_state', ['title' => 'Sin resultados', 'text' => 'Prueba con otros filtros.', 'icon' => 'users']) ?>
<?php else: ?>
<div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
    <thead><tr><th>Usuario</th><th>Rol</th><th>Estado</th><th>Verificaciones</th><th>Registro</th><th>Último acceso</th><th><span class="sr-only">Acciones</span></th></tr></thead>
    <tbody><?php foreach ($rows as $u): [$sl, $sc] = $statusBadge[$u['status']] ?? [$u['status'], 'badge-neutral']; ?>
        <tr>
            <td class="max-w-xs"><p class="truncate font-semibold"><?= esc($u['first_name'] . ' ' . $u['last_name']) ?></p><p class="truncate text-xs text-muted">#<?= (int) $u['id'] ?> · <?= esc($u['email']) ?></p></td>
            <td><span class="badge-neutral"><?= esc($u['role_name']) ?></span></td>
            <td><span class="<?= $sc ?>"><?= $sl ?></span></td>
            <td><?= component('verified_badges', ['badges' => ['email' => ! empty($u['email_verified_at']), 'phone' => ! empty($u['phone_verified_at']), 'identity' => ! empty($u['identity_verified_at'])], 'compact' => true]) ?></td>
            <td class="whitespace-nowrap text-muted"><?= esc(date_es($u['created_at'])) ?></td>
            <td class="whitespace-nowrap text-muted"><?= $u['last_login_at'] ? esc(time_ago($u['last_login_at'])) : '—' ?></td>
            <td class="text-right"><a href="<?= site_url('admin/usuarios/' . (int) $u['id']) ?>" class="btn-outline btn-sm">Ver</a></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/usuarios'), 'params' => $params]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
