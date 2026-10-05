<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php $statusBadge = ['pending' => ['Pendiente', 'badge-warning'], 'trialing' => ['Prueba', 'badge-info'], 'active' => ['Activa', 'badge-success'], 'past_due' => ['Pago atrasado', 'badge-danger'], 'cancelled' => ['Cancelada', 'badge-neutral'], 'expired' => ['Vencida', 'badge-neutral']]; ?>
<?= component('page_header', ['title' => 'Suscripciones', 'subtitle' => number_es($total) . ' resultados']) ?>

<div class="mb-6 grid gap-4 sm:grid-cols-2">
    <?= component('stat_card', ['label' => 'Suscripciones vigentes', 'value' => number_es($active), 'icon' => 'rotate']) ?>
    <?= component('stat_card', ['label' => 'Ingreso mensual recurrente (MRR)', 'value' => money($mrr), 'icon' => 'chart-line', 'hint' => 'Precios al contratar; anuales prorrateados']) ?>
</div>

<form method="get" class="card mb-5 grid gap-3 p-4 md:grid-cols-[1fr_11rem_11rem_auto]">
    <div><label class="sr-only" for="q">Buscar</label><input id="q" name="q" type="search" class="input" value="<?= esc($q, 'attr') ?>" placeholder="Nombre o correo"></div>
    <div><label class="sr-only" for="estado">Estado</label><select id="estado" name="estado" class="select"><option value="">Todo estado</option><?php foreach ($statusBadge as $k => [$l]): ?><option value="<?= $k ?>" <?= selected($k, $status) ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div><label class="sr-only" for="plan">Plan</label><select id="plan" name="plan" class="select"><option value="">Todos los planes</option><?php foreach ($plans as $p): ?><option value="<?= $p->id ?>" <?= selected($p->id, $planId) ?>><?= esc($p->name) ?></option><?php endforeach; ?></select></div>
    <button class="btn-primary"><?= icon('magnifying-glass') ?>Filtrar</button>
</form>

<?php if ($rows === []): ?><?= component('empty_state', ['title' => 'Sin suscripciones', 'text' => 'No hay suscripciones con estos filtros.', 'icon' => 'rotate']) ?>
<?php else: ?>
<div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
    <thead><tr><th>Usuario</th><th>Plan</th><th>Estado</th><th>Ciclo</th><th>Período actual</th><th class="text-right">Precio</th><th><span class="sr-only">Acciones</span></th></tr></thead>
    <tbody><?php foreach ($rows as $s): [$sl, $sc] = $statusBadge[$s['status']] ?? [$s['status'], 'badge-neutral']; $live = in_array($s['status'], ['active', 'trialing', 'past_due'], true); ?>
        <tr x-data="{ menu: false }">
            <td class="max-w-[13rem]"><a class="block truncate font-semibold hover:text-brand-ink" href="<?= site_url('admin/usuarios/' . (int) $s['user_id']) ?>"><?= esc($s['first_name'] . ' ' . $s['last_name']) ?></a><span class="block truncate text-xs text-muted"><?= esc($s['email']) ?></span></td>
            <td><span class="badge-brand"><?= esc($s['plan_name']) ?></span></td>
            <td><span class="<?= $sc ?>"><?= $sl ?></span><?php if ($s['cancel_at_period_end']): ?><span class="block text-xs text-warning">No se renovará</span><?php endif; ?></td>
            <td><?= $s['billing_cycle'] === 'yearly' ? 'Anual' : 'Mensual' ?></td>
            <td class="whitespace-nowrap text-xs text-muted"><?= $s['current_period_start'] ? esc(date_es($s['current_period_start'])) : '—' ?> → <?= $s['current_period_end'] ? esc(date_es($s['current_period_end'])) : '—' ?></td>
            <td class="whitespace-nowrap text-right font-semibold"><?= esc(money((int) $s['price_at_signup'])) ?></td>
            <td class="text-right"><?php if ($live): ?>
                <button type="button" class="btn-ghost btn-sm" @click="menu = !menu" x-show="!menu">Cancelar</button>
                <form x-cloak x-show="menu" action="<?= site_url('admin/suscripciones/' . (int) $s['id'] . '/cancelar') ?>" method="post" class="flex items-center justify-end gap-2" x-data="confirmForm('¿Cancelar esta suscripción?')" @submit="submit($event)"><?= csrf_field() ?>
                    <label class="flex items-center gap-1 whitespace-nowrap text-xs"><input type="checkbox" name="immediate" value="1" class="size-4 accent-brand"> Ahora</label><button class="btn-danger btn-sm">Confirmar</button></form>
            <?php endif; ?></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/suscripciones'), 'params' => $params]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
