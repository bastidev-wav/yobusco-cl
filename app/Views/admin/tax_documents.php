<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
/**
 * Cola de documentos tributarios.
 * @var list<array<string,mixed>> $rows @var int $total @var array<string,int> $stats @var array<string,string> $filters
 */
$statusBadge = ['pending' => ['Por emitir', 'badge-warning'], 'issued' => ['Emitido', 'badge-success'], 'voided' => ['Anulado', 'badge-neutral']];
$kindLabel   = ['boleta' => 'Boleta', 'factura' => 'Factura', 'nota_credito' => 'Nota de crédito'];
?>
<?= component('page_header', ['title' => 'Documentos SII', 'subtitle' => number_es($total) . ' documentos · boletas, facturas y notas de crédito']) ?>

<?php if (! $enabled): ?><p class="mb-5 rounded-2xl bg-warning-soft p-4 text-sm text-warning"><?= icon('triangle-exclamation') ?> La generación automática está desactivada (Configuración &gt; Facturación). Los pagos nuevos no crean documentos.</p><?php endif; ?>
<?php if (setting('tax.issuer_rut', '') === ''): ?><p class="mb-5 rounded-2xl bg-info-soft p-4 text-sm text-info"><?= icon('circle-info') ?> Completa los datos del emisor (razón social, RUT, giro y dirección) en <a class="font-semibold underline" href="<?= site_url('admin/configuracion?seccion=tax') ?>">Configuración &gt; Facturación (SII)</a>. Los necesitarás para emitir.</p><?php endif; ?>

<div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?= component('stat_card', ['label' => 'Por emitir', 'value' => number_es($stats['pending']), 'icon' => 'hourglass-half', 'hint' => 'Pagos confirmados sin documento']) ?>
    <?= component('stat_card', ['label' => 'Emitidos este mes', 'value' => number_es($stats['issued_month']), 'icon' => 'file-circle-check']) ?>
    <?= component('stat_card', ['label' => 'Neto del mes', 'value' => money($stats['net_month']), 'icon' => 'scale-balanced', 'hint' => 'Menos notas de crédito']) ?>
    <?= component('stat_card', ['label' => 'IVA del mes', 'value' => money($stats['vat_month']), 'icon' => 'percent', 'hint' => 'Débito fiscal']) ?>
</div>

<form method="get" class="card mb-5 grid gap-3 p-4 md:grid-cols-[1fr_9rem_10rem_9rem_9rem_auto]">
    <div><label class="sr-only" for="q">Buscar</label><input id="q" name="q" type="search" class="input" value="<?= esc($filters['q'], 'attr') ?>" placeholder="Cliente, correo, folio o ID de transacción"></div>
    <div><label class="sr-only" for="estado">Estado</label><select id="estado" name="estado" class="select"><option value="">Todo estado</option><?php foreach ($statusBadge as $k => [$l]): ?><option value="<?= $k ?>" <?= selected($k, $filters['status']) ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div><label class="sr-only" for="tipo">Tipo</label><select id="tipo" name="tipo" class="select"><option value="">Todo tipo</option><?php foreach ($kindLabel as $k => $l): ?><option value="<?= $k ?>" <?= selected($k, $filters['kind']) ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div><label class="sr-only" for="desde">Desde</label><input id="desde" name="desde" type="date" class="input" value="<?= esc($filters['from'], 'attr') ?>"></div>
    <div><label class="sr-only" for="hasta">Hasta</label><input id="hasta" name="hasta" type="date" class="input" value="<?= esc($filters['to'], 'attr') ?>"></div>
    <button class="btn-primary"><?= icon('magnifying-glass') ?>Filtrar</button>
</form>

<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-muted">Exporta lo emitido para tu contador (CSV compatible con Excel).</p>
    <form method="get" action="<?= site_url('admin/documentos/exportar') ?>" class="flex flex-wrap items-center gap-2">
        <label class="sr-only" for="x_desde">Desde</label><input id="x_desde" name="desde" type="date" class="input !w-auto" value="<?= date('Y-m-01') ?>">
        <label class="sr-only" for="x_hasta">Hasta</label><input id="x_hasta" name="hasta" type="date" class="input !w-auto" value="<?= date('Y-m-d') ?>">
        <button class="btn-outline"><?= icon('file-csv') ?>Exportar CSV</button>
    </form>
</div>

<?php if ($rows === []): ?><?= component('empty_state', ['title' => 'Sin documentos', 'text' => 'Los pagos confirmados aparecerán aquí listos para emitir.', 'icon' => 'file-invoice']) ?>
<?php else: ?>
<div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
    <thead><tr><th>Fecha</th><th>Documento</th><th>Cliente</th><th class="text-right">Total</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
    <tbody><?php foreach ($rows as $r): [$sl, $sc] = $statusBadge[$r['status']] ?? [$r['status'], 'badge-neutral']; ?>
        <tr>
            <td class="whitespace-nowrap"><?= esc(date_es($r['created_at'], true)) ?></td>
            <td><?= esc($kindLabel[$r['kind']] ?? $r['kind']) ?><span class="block text-xs text-muted"><?= $r['folio'] ? 'N° ' . (int) $r['folio'] : 'Código SII ' . (int) $r['dte_code'] ?></span></td>
            <td class="max-w-[14rem]"><span class="block truncate"><?= esc((string) ($r['buyer_name'] ?: $r['first_name'] . ' ' . $r['last_name'])) ?></span><span class="block truncate text-xs text-muted"><?= esc($r['email']) ?></span></td>
            <td class="whitespace-nowrap text-right font-semibold"><?= $r['kind'] === 'nota_credito' ? '−' : '' ?><?= esc(money((int) $r['total_amount'])) ?></td>
            <td><span class="<?= $sc ?>"><?= $sl ?></span><?php if ($r['provider'] === 'mock'): ?><span class="mt-1 block text-xs text-warning" title="Pago hecho con la pasarela de prueba: no corresponde emitir en el SII">Pago de prueba</span><?php endif; ?></td>
            <td class="text-right"><a class="<?= $r['status'] === 'pending' ? 'btn-primary' : 'btn-ghost' ?> btn-sm" href="<?= site_url('admin/documentos/' . (int) $r['id']) ?>"><?= $r['status'] === 'pending' ? 'Emitir' : 'Ver' ?></a></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/documentos'), 'params' => $params]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
