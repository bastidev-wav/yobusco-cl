<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?= component('page_header', ['title' => 'Auditoría', 'subtitle' => number_es($total) . ' registros · solo lectura']) ?>

<form method="get" class="card mb-5 grid gap-3 p-4 md:grid-cols-[1fr_12rem_8rem_9rem_9rem_auto]">
    <div><label class="sr-only" for="accion">Acción</label><input id="accion" name="accion" type="search" class="input" value="<?= esc($action, 'attr') ?>" placeholder="Acción (ej: login, role_changed)"></div>
    <div><label class="sr-only" for="entidad">Entidad</label><select id="entidad" name="entidad" class="select"><option value="">Toda entidad</option><?php foreach ($entities as $e): ?><option value="<?= esc($e, 'attr') ?>" <?= selected($e, $entity) ?>><?= esc($e) ?></option><?php endforeach; ?></select></div>
    <div><label class="sr-only" for="actor">ID de usuario</label><input id="actor" name="actor" type="number" min="1" class="input" value="<?= $actor ?: '' ?>" placeholder="ID usuario"></div>
    <div><label class="sr-only" for="desde">Desde</label><input id="desde" name="desde" type="date" class="input" value="<?= esc($from, 'attr') ?>"></div>
    <div><label class="sr-only" for="hasta">Hasta</label><input id="hasta" name="hasta" type="date" class="input" value="<?= esc($to, 'attr') ?>"></div>
    <button class="btn-primary"><?= icon('magnifying-glass') ?>Filtrar</button>
</form>

<?php if ($rows === []): ?><?= component('empty_state', ['title' => 'Sin registros', 'text' => 'No hay registros con estos filtros.', 'icon' => 'clipboard-list']) ?>
<?php else: ?>
<div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
    <thead><tr><th>Fecha</th><th>Acción</th><th>Entidad</th><th>Actor</th><th>IP</th><th><span class="sr-only">Acciones</span></th></tr></thead>
    <tbody><?php foreach ($rows as $r): $hasDetail = $r['old_values'] || $r['new_values'] || $r['metadata']; ?>
        <tr x-data="{ open: false }" class="align-top">
            <td class="whitespace-nowrap text-xs"><?= esc(date_es($r['created_at'], true)) ?></td>
            <td><span class="font-mono text-xs font-bold"><?= esc($r['action']) ?></span></td>
            <td class="text-xs text-muted"><?= esc((string) $r['entity_type']) ?><?= $r['entity_id'] ? ' #' . (int) $r['entity_id'] : '' ?></td>
            <td class="max-w-[12rem] text-xs"><?php if ($r['actor_id']): ?><a class="block truncate hover:text-brand-ink" href="<?= site_url('admin/usuarios/' . (int) $r['actor_id']) ?>"><?= esc(trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')) ?: 'Usuario #' . (int) $r['actor_id']) ?></a><span class="text-muted"><?= esc((string) $r['actor_role']) ?></span><?php else: ?><span class="text-muted">Sistema</span><?php endif; ?></td>
            <td class="whitespace-nowrap font-mono text-xs text-muted"><?= esc((string) $r['ip']) ?></td>
            <td class="text-right"><?php if ($hasDetail): ?><button type="button" class="btn-ghost btn-sm" @click="open = !open" :aria-expanded="open">Detalle</button><?php endif; ?>
                <?php if ($hasDetail): ?><div x-cloak x-show="open" x-transition class="mt-2 max-w-md rounded-xl bg-surface-2 p-3 text-left font-mono text-[11px] leading-relaxed break-words whitespace-pre-wrap"><?php foreach (['old_values' => 'Antes', 'new_values' => 'Después', 'metadata' => 'Contexto'] as $col => $label): if ($r[$col]): ?><strong class="font-sans text-xs"><?= $label ?></strong>
<?= esc(json_encode($r[$col], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>

<?php endif; endforeach; ?></div><?php endif; ?></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/logs'), 'params' => $params]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
