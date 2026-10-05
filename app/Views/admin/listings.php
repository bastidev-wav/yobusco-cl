<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php $modLabels = ['not_reviewed' => ['Sin revisar', 'badge-neutral'], 'approved' => ['Aprobada', 'badge-success'], 'flagged' => ['Marcada', 'badge-warning'], 'rejected' => ['Rechazada', 'badge-danger']]; ?>
<?= component('page_header', ['title' => 'Publicaciones', 'subtitle' => number_es($total) . ' resultados']) ?>

<form method="get" class="card mb-5 grid gap-3 p-4 md:grid-cols-[1fr_11rem_11rem_11rem_auto]">
    <div><label class="sr-only" for="q">Buscar</label><input id="q" name="q" value="<?= esc($q, 'attr') ?>" class="input" type="search" placeholder="Título, ID o correo del autor"></div>
    <div><label class="sr-only" for="tipo">Tipo</label><select id="tipo" name="tipo" class="select"><option value="">Todos los tipos</option><?php foreach (\App\Enums\ListingType::cases() as $t): ?><option value="<?= $t->value ?>" <?= selected($t->value, $type) ?>><?= esc($t->label()) ?></option><?php endforeach; ?></select></div>
    <div><label class="sr-only" for="estado">Estado</label><select id="estado" name="estado" class="select"><option value="">Todos los estados</option><?php foreach (\App\Enums\ListingStatus::cases() as $s): ?><option value="<?= $s->value ?>" <?= selected($s->value, $status) ?>><?= esc($s->label()) ?></option><?php endforeach; ?></select></div>
    <div><label class="sr-only" for="moderacion">Moderación</label><select id="moderacion" name="moderacion" class="select"><option value="">Toda moderación</option><?php foreach ($modLabels as $k => [$l]): ?><option value="<?= $k ?>" <?= selected($k, $mod) ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <button class="btn-primary"><?= icon('magnifying-glass') ?>Filtrar</button>
</form>

<?php if ($rows === []): ?><?= component('empty_state', ['title' => 'Sin resultados', 'text' => 'Prueba con otros filtros.', 'icon' => 'tags']) ?>
<?php else: ?>
<div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
    <thead><tr><th>Publicación</th><th>Autor</th><th>Estado</th><th>Moderación</th><th class="text-right">Riesgo</th><th>Creada</th><th><span class="sr-only">Acciones</span></th></tr></thead>
    <tbody><?php foreach ($rows as $r): [$ml, $mc] = $modLabels[$r['moderation_status']] ?? [$r['moderation_status'], 'badge-neutral']; $type = \App\Enums\ListingType::tryFrom($r['type']); ?>
        <tr>
            <td class="max-w-xs"><p class="truncate font-semibold"><?= esc($r['title'] ?: '(sin título)') ?></p><p class="text-xs text-muted">#<?= (int) $r['id'] ?> · <?= esc($type?->label() ?? $r['type']) ?> · <?= esc((string) $r['category_name']) ?><?= (int) $r['reports_count'] > 0 ? ' · <span class="font-semibold text-danger">' . (int) $r['reports_count'] . ' reportes</span>' : '' ?></p></td>
            <td class="max-w-[12rem]"><a class="block truncate hover:text-brand-ink" href="<?= site_url('admin/usuarios/' . (int) $r['user_id']) ?>"><?= esc($r['first_name'] . ' ' . $r['last_name']) ?></a><span class="block truncate text-xs text-muted"><?= esc($r['email']) ?></span></td>
            <td><?= component('listing_status', ['status' => $r['status']]) ?></td>
            <td><span class="<?= $mc ?>"><?= $ml ?></span></td>
            <td class="text-right font-bold tabular-nums <?= (int) $r['risk_score'] >= 60 ? 'text-danger' : ((int) $r['risk_score'] >= 30 ? 'text-warning' : 'text-muted') ?>"><?= (int) $r['risk_score'] ?></td>
            <td class="whitespace-nowrap text-muted"><?= esc(date_es($r['created_at'])) ?></td>
            <td class="text-right"><a href="<?= site_url('admin/publicaciones/' . (int) $r['id']) ?>" class="btn-outline btn-sm">Revisar</a></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/publicaciones'), 'params' => $params]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
