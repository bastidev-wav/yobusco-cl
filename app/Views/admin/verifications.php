<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
$tabs = ['pending' => 'Pendientes', 'verified' => 'Aprobadas', 'rejected' => 'Rechazadas'];
$items = []; foreach ($tabs as $k => $l) { $items[] = ['label' => $l, 'url' => site_url('admin/verificaciones') . '?estado=' . $k, 'active' => $status === $k]; }
?>
<?= component('page_header', ['title' => 'Verificaciones', 'subtitle' => number_es($total) . ' en esta vista']) ?>
<div class="mb-5"><?= component('tabs', ['items' => $items]) ?></div>
<?php if (! $canSensitive): ?><p class="mb-5 rounded-2xl bg-warning-soft p-4 text-sm text-warning"><?= icon('lock') ?> Tu rol no tiene acceso a documentos sensibles; puedes ver las solicitudes pero no los archivos adjuntos.</p><?php endif; ?>

<?php if ($rows === []): ?><?= component('empty_state', ['title' => 'Sin solicitudes', 'text' => 'No hay verificaciones en esta vista.', 'icon' => 'badge-check']) ?>
<?php else: ?>
    <div class="space-y-4"><?php foreach ($rows as $v): ?>
        <article class="card p-5"><div class="flex flex-col gap-4 lg:flex-row">
            <div class="min-w-0 flex-1">
                <div class="mb-2 flex flex-wrap items-center gap-2"><span class="badge-brand"><?= $v['type'] === 'identity' ? 'Identidad' : 'Empresa' ?></span><span class="text-xs text-muted"><?= esc(time_ago($v['created_at'])) ?></span><?php if ($v['type'] === 'identity' && ! $v['has_rut']): ?><span class="badge-warning">Sin RUT registrado</span><?php endif; ?></div>
                <p class="font-bold"><a class="hover:text-brand-ink" href="<?= site_url('admin/usuarios/' . (int) $v['user_id']) ?>"><?= esc($v['first_name'] . ' ' . $v['last_name']) ?></a> <span class="text-sm font-normal text-muted"><?= esc($v['email']) ?></span></p>
                <?php if ($v['notes']): ?><p class="mt-2 rounded-xl bg-surface-2 p-3 text-sm"><?= esc($v['notes']) ?></p><?php endif; ?>
                <?php if ($v['evidence_uuid'] && $canSensitive): ?><a class="mt-3 inline-block" href="<?= site_url('media/' . $v['evidence_uuid'] . '/large') ?>" target="_blank" rel="noopener"><img src="<?= esc(site_url('media/' . $v['evidence_uuid'] . '/medium'), 'attr') ?>" alt="Documento adjunto" class="max-h-56 rounded-xl border border-line" loading="lazy"></a><p class="mt-1 text-xs text-muted"><?= icon('eye') ?> Cada visualización queda en la auditoría. El archivo se elimina al resolver.</p>
                <?php elseif ($v['status'] !== 'pending'): ?><p class="mt-2 text-xs text-muted">Documento eliminado tras la revisión.</p><?php endif; ?>
            </div>
            <?php if ($status === 'pending'): ?>
                <form action="<?= site_url('admin/verificaciones/' . (int) $v['id'] . '/aprobar') ?>" method="post" class="w-full space-y-2 lg:w-72" x-data="{ reject: false }"><?= csrf_field() ?>
                    <div x-show="reject" x-cloak><label class="sr-only" for="vn_<?= (int) $v['id'] ?>">Motivo</label><textarea id="vn_<?= (int) $v['id'] ?>" name="note" rows="2" maxlength="480" class="textarea" placeholder="Motivo del rechazo (se informa al usuario)"></textarea></div>
                    <div class="grid grid-cols-2 gap-2"><button class="btn-primary btn-sm" x-show="!reject"><?= icon('check') ?>Aprobar</button>
                        <button type="button" class="btn-outline btn-sm !text-danger" x-show="!reject" @click="reject = true"><?= icon('xmark') ?>Rechazar</button>
                        <button type="submit" class="btn-danger btn-sm col-span-2" x-show="reject" x-cloak formaction="<?= site_url('admin/verificaciones/' . (int) $v['id'] . '/rechazar') ?>">Confirmar rechazo</button></div>
                </form>
            <?php else: ?><p class="text-xs text-muted">Resuelta <?= esc(time_ago((string) $v['reviewed_at'])) ?></p><?php endif; ?>
        </div></article>
    <?php endforeach; ?></div>
    <?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/verificaciones'), 'params' => $params]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
