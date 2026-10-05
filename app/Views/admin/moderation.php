<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
$tabs = ['pending' => 'Pendientes', 'in_review' => 'En revisión', 'escalated' => 'Escaladas', 'approved' => 'Aprobadas', 'rejected' => 'Rechazadas'];
$sevTone = ['low' => 'badge-neutral', 'medium' => 'badge-info', 'high' => 'badge-warning', 'critical' => 'badge-danger'];
$sevLabel = ['low' => 'Baja', 'medium' => 'Media', 'high' => 'Alta', 'critical' => 'Crítica'];
$typeLabel = ['listing' => 'Publicación', 'media' => 'Imagen', 'message' => 'Mensaje', 'user' => 'Usuario', 'review' => 'Reseña', 'profile' => 'Perfil'];
$sourceLabel = ['auto_text' => 'Texto automático', 'auto_image' => 'Imagen automática', 'fraud' => 'Antifraude', 'report' => 'Reporte', 'manual' => 'Manual', 'appeal' => 'Apelación'];
$flagText = static fn ($f): string => is_array($f) ? trim((string) ($f['code'] ?? $f['rule'] ?? $f['label'] ?? json_encode($f, JSON_UNESCAPED_UNICODE))) : (string) $f;
$open = in_array($status, ['pending', 'in_review', 'escalated'], true);
$return = '/' . trim(uri_string(), '/') . ($params ? '?' . http_build_query($params) : '');
?>
<?= component('page_header', ['title' => 'Cola de moderación', 'subtitle' => number_es($total) . ' elementos en esta vista']) ?>

<div class="mb-4"><?php $items = []; foreach ($tabs as $k => $l) { $items[] = ['label' => $l, 'url' => site_url('admin/moderacion') . '?estado=' . $k . ($type ? '&tipo=' . $type : ''), 'active' => $status === $k, 'count' => $stats[$k] ?? null]; } ?><?= component('tabs', ['items' => $items]) ?></div>

<form method="get" class="mb-5 flex flex-wrap items-center gap-3">
    <input type="hidden" name="estado" value="<?= esc($status, 'attr') ?>">
    <label class="sr-only" for="tipo">Tipo</label><select id="tipo" name="tipo" class="select !w-auto" @change="$el.form.submit()"><option value="">Todos los tipos</option><?php foreach ($typeLabel as $k => $l): ?><option value="<?= $k ?>" <?= selected($k, $type) ?>><?= $l ?></option><?php endforeach; ?></select>
    <label class="sr-only" for="sev">Severidad</label><select id="sev" name="severidad" class="select !w-auto" @change="$el.form.submit()"><option value="">Toda severidad</option><?php foreach ($sevLabel as $k => $l): ?><option value="<?= $k ?>" <?= selected($k, $severity) ?>><?= $l ?></option><?php endforeach; ?></select>
    <noscript><button class="btn-outline btn-sm">Filtrar</button></noscript>
</form>

<?php if ($rows === []): ?>
    <?= component('empty_state', ['title' => $open ? 'Todo al día' : 'Sin elementos', 'text' => $open ? 'No hay elementos esperando revisión con estos filtros.' : 'No hay elementos en este estado.', 'icon' => 'circle-check']) ?>
<?php else: ?>
    <div class="space-y-4">
        <?php foreach ($rows as $r): $p = $r['preview']; ?>
            <article class="card p-5" x-data="{ reject: false }">
                <div class="flex flex-col gap-4 lg:flex-row">
                    <div class="min-w-0 flex-1">
                        <div class="mb-2 flex flex-wrap items-center gap-2"><span class="badge-brand"><?= esc($typeLabel[$r['item_type']] ?? $r['item_type']) ?> #<?= (int) $r['item_id'] ?></span><span class="<?= $sevTone[$r['severity']] ?? 'badge-neutral' ?>"><?= esc($sevLabel[$r['severity']] ?? $r['severity']) ?></span><span class="badge-neutral"><?= esc($sourceLabel[$r['source']] ?? $r['source']) ?></span><span class="text-xs text-muted"><?= esc(time_ago($r['created_at'])) ?></span></div>
                        <p class="font-bold"><?= esc($r['reason']) ?></p>
                        <?php if ($r['flags'] !== []): ?><ul class="mt-2 flex flex-wrap gap-1.5"><?php foreach (array_slice($r['flags'], 0, 8) as $f): ?><li class="chip !py-0.5 text-xs"><?= esc($flagText($f)) ?></li><?php endforeach; ?></ul><?php endif; ?>

                        <?php if ($p && $r['item_type'] === 'listing'): ?>
                            <div class="mt-3 rounded-xl bg-surface-2 p-3 text-sm"><a class="font-semibold hover:text-brand-ink" href="<?= site_url('admin/publicaciones/' . (int) $p['id']) ?>"><?= esc($p['title'] ?: '(sin título)') ?></a><p class="mt-1 line-clamp-3 text-xs text-muted"><?= esc((string) $p['description']) ?></p><p class="mt-1 text-xs text-muted">Autor: <a class="underline" href="<?= site_url('admin/usuarios/' . (int) $p['user_id']) ?>"><?= esc($p['email']) ?></a></p></div>
                        <?php elseif ($p && $r['item_type'] === 'media'): ?>
                            <a class="mt-3 inline-block" href="<?= site_url('media/' . $p['uuid'] . '/large') ?>" target="_blank" rel="noopener"><img src="<?= esc(media_url($p['uuid'], 'medium'), 'attr') ?>" alt="Imagen en revisión" class="max-h-56 rounded-xl border border-line" loading="lazy"></a><p class="mt-1 text-xs text-muted"><?= esc($p['original_name']) ?> · <?= esc($p['context']) ?> · puntaje <?= esc((string) $p['moderation_score']) ?></p>
                        <?php elseif ($p && $r['item_type'] === 'message'): ?><p class="mt-3 rounded-xl bg-surface-2 p-3 text-sm"><?= esc((string) $p['body']) ?></p>
                        <?php elseif ($p && $r['item_type'] === 'review'): ?><p class="mt-3 rounded-xl bg-surface-2 p-3 text-sm"><?= esc(str_repeat('★', (int) $p['rating'])) ?> <?= esc((string) $p['comment']) ?></p>
                        <?php endif; ?>
                        <?php if (! $open && $r['decision_note']): ?><p class="mt-3 text-xs text-muted">Nota: <?= esc($r['decision_note']) ?></p><?php endif; ?>
                    </div>

                    <?php if ($open): ?>
                        <form action="<?= site_url('admin/moderacion/' . (int) $r['id']) ?>" method="post" class="w-full space-y-2 lg:w-72"><?= csrf_field() ?><input type="hidden" name="return" value="<?= esc($return, 'attr') ?>">
                            <label class="sr-only" for="note_<?= (int) $r['id'] ?>">Nota</label><textarea id="note_<?= (int) $r['id'] ?>" name="note" rows="2" maxlength="480" class="textarea" placeholder="Nota o motivo (obligatorio al rechazar publicaciones)"></textarea>
                            <?php if ($r['item_type'] === 'media'): ?><label class="flex items-center gap-2 text-xs"><input type="checkbox" name="block_hash" value="1" class="size-4 accent-brand"> Bloquear esta imagen en futuras subidas</label><?php endif; ?>
                            <div class="grid grid-cols-2 gap-2"><button name="decision" value="approve" class="btn-primary btn-sm"><?= icon('check') ?>Aprobar</button><button name="decision" value="reject" class="btn-outline btn-sm !text-danger"><?= icon('xmark') ?>Rechazar</button></div>
                            <div class="grid grid-cols-2 gap-2"><button name="decision" value="assign" class="btn-ghost btn-sm">Asignarme</button><button name="decision" value="escalate" class="btn-ghost btn-sm">Escalar</button></div>
                        </form>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/moderacion'), 'params' => $params]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
