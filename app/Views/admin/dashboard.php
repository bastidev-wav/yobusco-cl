<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
$statusTotal = fn (string ...$s): int => array_sum(array_map(fn ($k) => (int) ($byStatus[$k] ?? 0), $s));
$typeLabels  = ['PRODUCT' => 'Productos', 'SERVICE' => 'Servicios', 'REQUEST' => 'Solicitudes', 'JOB' => 'Empleos', 'PROPERTY_SALE' => 'Venta de propiedades', 'PROPERTY_RENT' => 'Arriendos', 'BUSINESS' => 'Negocios', 'OTHER' => 'Otros'];
$can = static fn (string $p): bool => service('auth')->can($p);
$ev  = static fn (string $k): int => (int) ($events[$k] ?? 0);
?>
<?= component('page_header', ['title' => 'Panel de administración', 'subtitle' => 'Últimos 30 días · ' . date_es(date('Y-m-d'))]) ?>

<?php if (($moderation['pending'] ?? 0) + ($moderation['appeals_pending'] ?? 0) + ($moderation['reports_open'] ?? 0) > 0): ?>
    <div class="mb-6 grid gap-3 sm:grid-cols-3">
        <?php if ($can('listings.moderate')): ?><a href="<?= site_url('admin/moderacion') ?>" class="card flex items-center gap-4 p-4 hover:border-brand"><span class="flex size-11 items-center justify-center rounded-xl bg-warning-soft text-warning"><?= icon('shield-halved') ?></span><span><span class="block text-2xl font-extrabold"><?= (int) ($moderation['pending'] ?? 0) ?></span><span class="text-xs text-muted">En cola de moderación</span></span></a><?php endif; ?>
        <?php if ($can('reports.handle')): ?><a href="<?= site_url('admin/reportes') ?>" class="card flex items-center gap-4 p-4 hover:border-brand"><span class="flex size-11 items-center justify-center rounded-xl bg-danger-soft text-danger"><?= icon('flag') ?></span><span><span class="block text-2xl font-extrabold"><?= (int) ($moderation['reports_open'] ?? 0) ?></span><span class="text-xs text-muted">Reportes abiertos</span></span></a><?php endif; ?>
        <?php if ($can('appeals.handle')): ?><a href="<?= site_url('admin/apelaciones') ?>" class="card flex items-center gap-4 p-4 hover:border-brand"><span class="flex size-11 items-center justify-center rounded-xl bg-info-soft text-info"><?= icon('scale-balanced') ?></span><span><span class="block text-2xl font-extrabold"><?= (int) ($moderation['appeals_pending'] ?? 0) ?></span><span class="text-xs text-muted">Apelaciones por resolver</span></span></a><?php endif; ?>
    </div>
<?php endif; ?>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?= component('stat_card', ['label' => 'Usuarios', 'value' => number_es($users['total']), 'icon' => 'users', 'hint' => '+' . $users['week'] . ' esta semana · +' . $users['month'] . ' en 30 días']) ?>
    <?= component('stat_card', ['label' => 'Publicaciones activas', 'value' => number_es($statusTotal('published')), 'icon' => 'tags', 'hint' => $statusTotal('pending') . ' pendientes · ' . $statusTotal('draft') . ' borradores']) ?>
    <?= component('stat_card', ['label' => 'Ingresos (30 días)', 'value' => money($revenue), 'icon' => 'sack-dollar', 'hint' => $pendingPayments . ' pagos pendientes > 24 h']) ?>
    <?= component('stat_card', ['label' => 'Búsquedas (30 días)', 'value' => number_es($ev('search')), 'icon' => 'magnifying-glass', 'hint' => number_es($ev('view_listing')) . ' visitas a publicaciones']) ?>
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-3">
    <section class="card p-5"><?= component('bar_chart', ['series' => $newUsers, 'title' => 'Registros por día', 'unit' => '']) ?></section>
    <section class="card p-5"><?= component('bar_chart', ['series' => $published, 'title' => 'Publicaciones nuevas por día']) ?></section>
    <section class="card p-5"><?= component('bar_chart', ['series' => $revenueSeries, 'title' => 'Ingresos por día', 'money' => true]) ?></section>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-3">
    <section class="card p-5" aria-labelledby="embudo">
        <h2 id="embudo" class="mb-4 text-sm font-bold">Actividad (30 días)</h2>
        <dl class="space-y-2 text-sm">
            <?php foreach ([['register', 'Registros', 'user-plus'], ['publish_listing', 'Publicaciones', 'tags'], ['contact_user', 'Contactos', 'comments'], ['send_quote', 'Cotizaciones', 'file-invoice-dollar'], ['accept_quote', 'Cotizaciones aceptadas', 'handshake'], ['favorite', 'Favoritos', 'heart'], ['subscribe', 'Suscripciones', 'crown'], ['purchase', 'Compras de créditos', 'coins'], ['report', 'Reportes', 'flag']] as [$k, $label, $ic]): ?>
                <div class="flex items-center justify-between gap-3"><dt class="flex items-center gap-2 text-muted"><?= icon($ic, 'w-4 text-center') ?><?= $label ?></dt><dd class="font-bold tabular-nums"><?= number_es($ev($k)) ?></dd></div>
            <?php endforeach; ?>
        </dl>
    </section>

    <section class="card p-5" aria-labelledby="tipos">
        <h2 id="tipos" class="mb-4 text-sm font-bold">Publicaciones por tipo</h2>
        <?php $totalType = array_sum($byType) ?: 1; ?>
        <ul class="space-y-3 text-sm"><?php foreach ($typeLabels as $code => $label): $n = (int) ($byType[$code] ?? 0); ?>
            <li><div class="flex justify-between"><span><?= $label ?></span><span class="font-bold tabular-nums"><?= number_es($n) ?></span></div><div class="mt-1 h-1.5 overflow-hidden rounded-full bg-surface-2"><div class="h-full rounded-full bg-brand" x-data :style="{ width: '<?= (int) round($n / $totalType * 100) ?>%' }"></div></div></li>
        <?php endforeach; ?></ul>
        <?php if ($subs !== []): ?><h3 class="mb-2 mt-6 text-sm font-bold">Suscripciones activas</h3><ul class="space-y-1 text-sm"><?php foreach ($subs as $s): ?><li class="flex justify-between"><span><?= esc($s['name']) ?></span><span class="font-bold"><?= (int) $s['total'] ?></span></li><?php endforeach; ?></ul><?php endif; ?>
    </section>

    <section class="card p-5" aria-labelledby="salud">
        <h2 id="salud" class="mb-4 text-sm font-bold">Estado del sistema</h2>
        <ul class="space-y-3 text-sm"><?php foreach (['queue' => 'Cola de tareas', 'mail' => 'Correo', 'sms' => 'SMS', 'pay' => 'Pagos', 'gd' => 'Imágenes'] as $k => $label): $h = $health[$k]; ?>
            <li class="flex items-start gap-3"><span class="mt-0.5 <?= $h['ok'] ? 'text-success' : 'text-warning' ?>"><?= icon($h['ok'] ? 'circle-check' : 'triangle-exclamation') ?></span><span><span class="block font-semibold"><?= $label ?></span><span class="block text-xs text-muted"><?= esc($h['detail']) ?></span></span></li>
        <?php endforeach; ?></ul>
        <p class="mt-4 rounded-xl bg-surface-2 p-3 text-xs text-muted">Entorno: <strong><?= esc(ENVIRONMENT) ?></strong>. Los drivers “log” y “mock” son solo para desarrollo.</p>
    </section>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="card p-5" aria-labelledby="zero">
        <div class="mb-3 flex items-center justify-between"><h2 id="zero" class="text-sm font-bold">Búsquedas sin resultados</h2><span class="badge-brand">Oportunidades</span></div>
        <?php if ($zero === []): ?><p class="text-sm text-muted">Sin datos todavía.</p><?php else: ?><ul class="divide-y divide-line text-sm"><?php foreach ($zero as $z): ?><li class="flex items-center justify-between gap-3 py-2"><span class="truncate font-semibold"><?= esc($z['query']) ?></span><span class="shrink-0 text-xs text-muted"><?= (int) $z['total'] ?> búsquedas · <?= (int) $z['converted'] ?> solicitudes</span></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
    <section class="card p-5" aria-labelledby="topq">
        <h2 id="topq" class="mb-3 text-sm font-bold">Búsquedas más frecuentes</h2>
        <?php if ($top === []): ?><p class="text-sm text-muted">Sin datos todavía.</p><?php else: ?><ul class="divide-y divide-line text-sm"><?php foreach ($top as $t): ?><li class="flex items-center justify-between gap-3 py-2"><span class="truncate font-semibold"><?= esc($t['query']) ?></span><span class="shrink-0 text-xs text-muted"><?= (int) $t['total'] ?> veces · ~<?= (int) round((float) $t['avg_results']) ?> resultados</span></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
</div>

<?php if ($can('logs.view')): ?>
<section class="card mt-6 p-5" aria-labelledby="act">
    <div class="mb-3 flex items-center justify-between"><h2 id="act" class="text-sm font-bold">Actividad administrativa reciente</h2><a href="<?= site_url('admin/logs') ?>" class="text-xs font-semibold text-brand-ink hover:underline">Ver auditoría</a></div>
    <ul class="divide-y divide-line text-sm"><?php foreach ($recent as $r): ?><li class="flex flex-wrap items-center justify-between gap-2 py-2"><span><span class="font-semibold"><?= esc($r['action']) ?></span> <span class="text-muted"><?= esc((string) $r['entity_type']) ?><?= $r['entity_id'] ? ' #' . (int) $r['entity_id'] : '' ?></span></span><span class="text-xs text-muted"><?= $r['actor_id'] ? 'Usuario #' . (int) $r['actor_id'] : 'Sistema' ?> · <?= esc(time_ago($r['created_at'])) ?></span></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>
<?= $this->endSection() ?>
