<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
$statusBadge = ['pending' => ['Pendiente', 'badge-warning'], 'authorized' => ['Autorizado', 'badge-info'], 'paid' => ['Pagado', 'badge-success'], 'failed' => ['Fallido', 'badge-danger'], 'cancelled' => ['Cancelado', 'badge-neutral'], 'refunded' => ['Reembolsado', 'badge-neutral']];
$purposeLabel = ['subscription' => 'Suscripción', 'credits' => 'Créditos', 'promotion' => 'Promoción', 'other' => 'Otro'];
?>
<?= component('page_header', ['title' => 'Pagos', 'subtitle' => number_es($total) . ' pagos']) ?>

<section class="card mb-6 p-5" aria-labelledby="gw-title">
    <h2 id="gw-title" class="text-base font-bold">Pasarelas de pago</h2>
    <p class="mt-1 text-xs text-muted">Un proveedor se ofrece a los clientes solo si está habilitado (<code>payments.driver</code>) y tiene sus credenciales en <code>.env</code>. Guía: docs/PAGOS.md.</p>
    <div class="table-wrap mt-3" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
        <thead><tr><th>Proveedor</th><th>Estado</th><th>Entorno</th><th>Renovación automática</th><th>Falta en .env</th></tr></thead>
        <tbody><?php foreach ($providers as $gw): ?>
            <tr>
                <td class="font-semibold"><?= esc($gw['label']) ?></td>
                <td><?php if ($gw['available']): ?><span class="badge-success">Visible para los clientes</span><?php elseif (! $gw['enabled']): ?><span class="badge-neutral">No habilitado</span><?php else: ?><span class="badge-warning">Oculto: faltan credenciales</span><?php endif; ?></td>
                <td class="text-sm"><?= esc($gw['environment']) ?></td>
                <td><?= $gw['recurring'] ? '<span class="badge-success">Sí</span>' : '<span class="text-muted">No</span>' ?></td>
                <td class="font-mono text-xs"><?= $gw['missing'] === [] ? '—' : esc(implode(', ', $gw['missing'])) ?></td>
            </tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php foreach ($providers as $gw): if ($gw['code'] === 'mock' && $gw['available']): ?><p class="mt-3 rounded-xl bg-warning-soft p-3 text-sm text-warning"><?= icon('triangle-exclamation') ?> La pasarela de <strong>prueba</strong> está activa: no cobra dinero real. Quítala de <code>payments.driver</code> antes de salir a producción.</p><?php endif; endforeach; ?>
</section>

<div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?= component('stat_card', ['label' => 'Cobrado en el período', 'value' => money((float) $totals['paid']), 'icon' => 'sack-dollar', 'hint' => number_es($totals['paid_count']) . ' pagos confirmados']) ?>
    <?= component('stat_card', ['label' => 'Reembolsado', 'value' => money((float) $totals['refunded']), 'icon' => 'rotate-left']) ?>
    <?= component('stat_card', ['label' => 'Fallidos', 'value' => number_es($totals['failed_count']), 'icon' => 'circle-xmark']) ?>
    <?= component('stat_card', ['label' => 'Neto', 'value' => money((float) $totals['paid'] - (float) $totals['refunded']), 'icon' => 'scale-balanced']) ?>
</div>

<form method="get" class="card mb-5 grid gap-3 p-4 md:grid-cols-[1fr_9rem_9rem_9rem_9rem_auto]">
    <div><label class="sr-only" for="q">Buscar</label><input id="q" name="q" type="search" class="input" value="<?= esc($q, 'attr') ?>" placeholder="ID de transacción, referencia o correo"></div>
    <div><label class="sr-only" for="estado">Estado</label><select id="estado" name="estado" class="select"><option value="">Todo estado</option><?php foreach ($statusBadge as $k => [$l]): ?><option value="<?= $k ?>" <?= selected($k, $status) ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div><label class="sr-only" for="concepto">Concepto</label><select id="concepto" name="concepto" class="select"><option value="">Todo concepto</option><?php foreach ($purposeLabel as $k => $l): ?><option value="<?= $k ?>" <?= selected($k, $purpose) ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div><label class="sr-only" for="desde">Desde</label><input id="desde" name="desde" type="date" class="input" value="<?= esc($from, 'attr') ?>"></div>
    <div><label class="sr-only" for="hasta">Hasta</label><input id="hasta" name="hasta" type="date" class="input" value="<?= esc($to, 'attr') ?>"></div>
    <button class="btn-primary"><?= icon('magnifying-glass') ?>Filtrar</button>
</form>

<?php if ($rows === []): ?><?= component('empty_state', ['title' => 'Sin pagos', 'text' => 'No hay pagos en este período con esos filtros.', 'icon' => 'receipt']) ?>
<?php else: ?>
<div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
    <thead><tr><th>Fecha</th><th>Usuario</th><th>Concepto</th><th class="text-right">Monto</th><th>Estado</th><th>Pasarela</th><th><span class="sr-only">Acciones</span></th></tr></thead>
    <tbody><?php foreach ($rows as $p): [$sl, $sc] = $statusBadge[$p['status']] ?? [$p['status'], 'badge-neutral']; ?>
        <tr x-data="{ refund: false }">
            <td class="whitespace-nowrap"><?= esc(date_es($p['created_at'], true)) ?></td>
            <td class="max-w-[12rem]"><a class="block truncate hover:text-brand-ink" href="<?= site_url('admin/usuarios/' . (int) $p['user_id']) ?>"><?= esc($p['first_name'] . ' ' . $p['last_name']) ?></a><span class="block truncate text-xs text-muted"><?= esc($p['email']) ?></span></td>
            <td><?= esc($purposeLabel[$p['purpose']] ?? $p['purpose']) ?><?php if (! empty($p['metadata']['label'])): ?><span class="block text-xs text-muted"><?= esc($p['metadata']['label']) ?></span><?php endif; ?></td>
            <td class="whitespace-nowrap text-right font-semibold"><?= esc(money((float) $p['amount'], $p['currency'])) ?></td>
            <td><span class="<?= $sc ?>"><?= $sl ?></span><?php if ($p['failure_reason']): ?><span class="block text-xs text-danger"><?= esc($p['failure_reason']) ?></span><?php endif; ?><?php if (! empty($p['metadata']['refund_reason'])): ?><span class="block text-xs text-muted"><?= esc($p['metadata']['refund_reason']) ?></span><?php endif; ?></td>
            <td class="text-xs text-muted"><?= esc($p['provider']) ?><span class="block font-mono"><?= esc(substr((string) $p['transaction_id'], 0, 14)) ?>…</span></td>
            <td class="text-right"><?php if ($canRefund && $p['status'] === 'paid'): ?>
                <button type="button" class="btn-ghost btn-sm" @click="refund = !refund" x-show="!refund">Reembolsar</button>
                <form x-cloak x-show="refund" action="<?= site_url('admin/pagos/' . (int) $p['id'] . '/reembolsar') ?>" method="post" class="flex min-w-60 items-center gap-2" x-data="confirmForm('¿Marcar este pago como reembolsado?')" @submit="submit($event)"><?= csrf_field() ?><input name="reason" class="input" minlength="5" maxlength="250" placeholder="Motivo" required><button class="btn-danger btn-sm">OK</button></form>
            <?php endif; ?></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/pagos'), 'params' => $params]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
