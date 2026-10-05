<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
$tabs = ['open' => 'Abiertos', 'reviewing' => 'En revisión', 'resolved' => 'Resueltos', 'dismissed' => 'Descartados'];
$items = []; foreach ($tabs as $k => $l) { $items[] = ['label' => $l, 'url' => site_url('admin/reportes') . '?estado=' . $k, 'active' => $status === $k]; }
$targetLabel = ['listing' => 'Publicación', 'user' => 'Usuario', 'message' => 'Mensaje', 'review' => 'Reseña', 'media' => 'Imagen', 'conversation' => 'Conversación'];
$pending = in_array($status, ['open', 'reviewing'], true);
?>
<?= component('page_header', ['title' => 'Reportes', 'subtitle' => number_es($total) . ' en esta vista']) ?>
<div class="mb-4"><?= component('tabs', ['items' => $items]) ?></div>

<form method="get" class="mb-5 flex flex-wrap gap-3"><input type="hidden" name="estado" value="<?= esc($status, 'attr') ?>">
    <label class="sr-only" for="tipo">Tipo</label><select id="tipo" name="tipo" class="select !w-auto" @change="$el.form.submit()"><option value="">Todos los tipos</option><?php foreach ($targetLabel as $k => $l): ?><option value="<?= $k ?>" <?= selected($k, $target) ?>><?= $l ?></option><?php endforeach; ?></select>
    <label class="sr-only" for="motivo">Motivo</label><select id="motivo" name="motivo" class="select !w-auto" @change="$el.form.submit()"><option value="">Todos los motivos</option><?php foreach (\App\Services\ReportService::REASONS as $k => $l): ?><option value="<?= $k ?>" <?= selected($k, $reason) ?>><?= esc($l) ?></option><?php endforeach; ?></select>
</form>

<?php if ($rows === []): ?><?= component('empty_state', ['title' => $pending ? 'Sin reportes pendientes' : 'Sin reportes', 'text' => 'No hay reportes en esta vista.', 'icon' => 'flag']) ?>
<?php else: ?>
    <div class="space-y-4">
        <?php foreach ($rows as $r): ?>
            <article class="card p-5">
                <div class="flex flex-col gap-4 lg:flex-row">
                    <div class="min-w-0 flex-1">
                        <div class="mb-2 flex flex-wrap items-center gap-2"><span class="badge-danger"><?= esc(\App\Services\ReportService::REASONS[$r['reason']] ?? $r['reason']) ?></span><span class="badge-neutral"><?= esc($targetLabel[$r['target_type']] ?? $r['target_type']) ?></span>
                            <?php if ($r['same_target'] > 1): ?><span class="badge-warning"><?= (int) $r['same_target'] ?> reportes sobre lo mismo</span><?php endif; ?><span class="text-xs text-muted"><?= esc(time_ago($r['created_at'])) ?></span></div>
                        <p class="font-bold"><?php if ($r['target_label']['url']): ?><a class="hover:text-brand-ink" href="<?= esc($r['target_label']['url'], 'attr') ?>"><?= esc($r['target_label']['label']) ?></a><?php else: ?><?= esc($r['target_label']['label']) ?><?php endif; ?></p>
                        <?php if ($r['details']): ?><p class="mt-2 rounded-xl bg-surface-2 p-3 text-sm"><?= esc($r['details']) ?></p><?php endif; ?>
                        <p class="mt-2 text-xs text-muted">Reportado por <?= esc((string) $r['reporter_email']) ?></p>
                        <?php if (! $pending && $r['resolution_note']): ?><p class="mt-2 text-xs text-muted"><strong>Resolución:</strong> <?= esc($r['resolution_note']) ?></p><?php endif; ?>
                    </div>
                    <?php if ($pending): ?>
                        <form action="<?= site_url('admin/reportes/' . (int) $r['id']) ?>" method="post" class="w-full space-y-2 lg:w-72"><?= csrf_field() ?>
                            <label class="sr-only" for="n_<?= (int) $r['id'] ?>">Nota</label><textarea id="n_<?= (int) $r['id'] ?>" name="note" rows="2" maxlength="900" class="textarea" placeholder="Nota de resolución"></textarea>
                            <?php if ($r['target_type'] === 'listing'): ?><label class="flex items-center gap-2 text-xs"><input type="checkbox" name="take_action" value="1" class="size-4 accent-brand"> Si el reporte es válido, retirar la publicación</label><?php endif; ?>
                            <div class="grid grid-cols-2 gap-2"><button name="status" value="resolved" class="btn-primary btn-sm">Válido</button><button name="status" value="dismissed" class="btn-outline btn-sm">Descartar</button></div>
                            <?php if ($r['status'] === 'open'): ?><button name="status" value="reviewing" class="btn-ghost btn-sm w-full">Marcar en revisión</button><?php endif; ?>
                        </form>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/reportes'), 'params' => $params]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
