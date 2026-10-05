<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
$tabs = ['pending' => 'Pendientes', 'accepted' => 'Aceptadas', 'rejected' => 'Rechazadas'];
$items = []; foreach ($tabs as $k => $l) { $items[] = ['label' => $l, 'url' => site_url('admin/apelaciones') . '?estado=' . $k, 'active' => $status === $k]; }
?>
<?= component('page_header', ['title' => 'Apelaciones', 'subtitle' => number_es($total) . ' en esta vista']) ?>
<div class="mb-5"><?= component('tabs', ['items' => $items]) ?></div>

<?php if ($rows === []): ?><?= component('empty_state', ['title' => 'Sin apelaciones', 'text' => 'No hay apelaciones en esta vista.', 'icon' => 'scale-balanced']) ?>
<?php else: ?>
    <div class="space-y-4"><?php foreach ($rows as $a): $it = $a['item']; ?>
        <article class="card p-5"><div class="flex flex-col gap-4 lg:flex-row">
            <div class="min-w-0 flex-1">
                <div class="mb-2 flex flex-wrap items-center gap-2"><span class="badge-brand"><?= $a['item_type'] === 'listing' ? 'Publicación' : ($a['item_type'] === 'media' ? 'Imagen' : 'Cuenta') ?> #<?= (int) $a['item_id'] ?></span><span class="text-xs text-muted"><?= esc(time_ago($a['created_at'])) ?></span></div>
                <p class="text-sm"><a class="font-semibold hover:text-brand-ink" href="<?= site_url('admin/usuarios/' . (int) $a['user_id']) ?>"><?= esc($a['first_name'] . ' ' . $a['last_name']) ?></a> <span class="text-muted">(<?= esc($a['email']) ?>)</span></p>
                <blockquote class="mt-3 rounded-xl border-l-4 border-brand bg-surface-2 p-3 text-sm"><?= esc($a['message']) ?></blockquote>
                <?php if ($it && $a['item_type'] === 'listing'): ?><p class="mt-3 text-sm"><strong>Publicación:</strong> <a class="hover:text-brand-ink" href="<?= site_url('admin/publicaciones/' . (int) $it['id']) ?>"><?= esc((string) $it['title']) ?></a><?php if ($it['rejection_reason']): ?><span class="block text-xs text-danger">Motivo del rechazo: <?= esc($it['rejection_reason']) ?></span><?php endif; ?></p>
                <?php elseif ($it && $a['item_type'] === 'media'): ?><a class="mt-3 inline-block" href="<?= site_url('media/' . $it['uuid'] . '/large') ?>" target="_blank" rel="noopener"><img src="<?= esc(media_url($it['uuid'], 'medium'), 'attr') ?>" alt="Imagen apelada" class="max-h-48 rounded-xl border border-line" loading="lazy"></a><p class="text-xs text-muted"><?= esc($it['original_name']) ?> · <?= esc($it['moderation_status']) ?> · puntaje <?= esc((string) $it['moderation_score']) ?></p><?php endif; ?>
                <?php if ($status !== 'pending' && $a['response']): ?><p class="mt-3 text-xs text-muted"><strong>Respuesta:</strong> <?= esc($a['response']) ?></p><?php endif; ?>
            </div>
            <?php if ($status === 'pending'): ?>
                <form action="<?= site_url('admin/apelaciones/' . (int) $a['id']) ?>" method="post" class="w-full space-y-2 lg:w-72"><?= csrf_field() ?>
                    <label class="sr-only" for="resp_<?= (int) $a['id'] ?>">Respuesta</label><textarea id="resp_<?= (int) $a['id'] ?>" name="response" rows="3" minlength="5" maxlength="900" class="textarea" placeholder="Respuesta para el usuario (obligatoria)" required></textarea>
                    <div class="grid grid-cols-2 gap-2"><button name="decision" value="accept" class="btn-primary btn-sm"><?= icon('check') ?>Aceptar</button><button name="decision" value="reject" class="btn-outline btn-sm !text-danger"><?= icon('xmark') ?>Rechazar</button></div>
                    <p class="text-xs text-muted">Aceptar restaura la publicación o la imagen.</p>
                </form>
            <?php endif; ?>
        </div></article>
    <?php endforeach; ?></div>
    <?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/apelaciones'), 'params' => $params]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
