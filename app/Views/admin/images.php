<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
$tabs = ['pendientes' => 'Por revisar', 'bloqueadas' => 'Bloqueadas', 'hashes' => 'Hashes bloqueados'];
$items = []; foreach ($tabs as $k => $l) { $items[] = ['label' => $l, 'url' => site_url('admin/imagenes') . '?ver=' . $k, 'active' => $tab === $k]; }
$flagText = static fn ($f): string => is_array($f) ? trim((string) ($f['code'] ?? $f['label'] ?? json_encode($f, JSON_UNESCAPED_UNICODE))) : (string) $f;
?>
<?= component('page_header', ['title' => 'Moderación de imágenes', 'subtitle' => number_es($total) . ' elementos · Proveedores activos: ' . implode(', ', $providers)]) ?>
<div class="mb-5"><?= component('tabs', ['items' => $items]) ?></div>

<?php if ($rows === []): ?>
    <?= component('empty_state', ['title' => 'Nada por aquí', 'text' => $tab === 'pendientes' ? 'No hay imágenes esperando revisión manual.' : 'Sin elementos.', 'icon' => 'images']) ?>
<?php elseif ($tab === 'hashes'): ?>
    <div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table"><thead><tr><th>SHA-256</th><th>pHash</th><th>Motivo</th><th>Por</th><th>Fecha</th></tr></thead>
        <tbody><?php foreach ($rows as $h): ?><tr><td class="font-mono text-xs"><?= esc(substr((string) $h['sha256'], 0, 16)) ?>…</td><td class="font-mono text-xs"><?= esc((string) $h['phash']) ?></td><td><?= esc((string) $h['reason']) ?></td><td class="text-xs text-muted"><?= esc((string) ($h['admin_email'] ?? 'Sistema')) ?></td><td class="whitespace-nowrap text-muted"><?= esc(date_es($h['created_at'])) ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php else: ?>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <?php foreach ($rows as $m): $flags = json_decode((string) ($m['flags'] ?? $m['moderation_flags'] ?? '[]'), true) ?: []; ?>
            <article class="card overflow-hidden">
                <a href="<?= site_url('media/' . $m['uuid'] . '/large') ?>" target="_blank" rel="noopener"><img src="<?= esc(media_url($m['uuid'], 'medium'), 'attr') ?>" alt="Imagen a revisar" class="aspect-[4/3] w-full bg-surface-2 object-cover" loading="lazy"></a>
                <div class="space-y-3 p-4">
                    <div class="flex flex-wrap items-center gap-2 text-xs"><span class="badge-neutral"><?= esc($m['context']) ?></span><span class="badge-info">Puntaje <?= esc((string) $m['moderation_score']) ?></span><?php if (! empty($m['severity'])): ?><span class="badge-warning"><?= esc($m['severity']) ?></span><?php endif; ?></div>
                    <?php if (! empty($m['reason'])): ?><p class="text-sm font-semibold"><?= esc($m['reason']) ?></p><?php endif; ?>
                    <?php if ($flags !== []): ?><ul class="flex flex-wrap gap-1.5"><?php foreach (array_slice($flags, 0, 6) as $f): ?><li class="chip !py-0.5 text-[11px]"><?= esc($flagText($f)) ?></li><?php endforeach; ?></ul><?php endif; ?>
                    <p class="truncate text-xs text-muted"><?= esc((string) $m['original_name']) ?> · <a class="underline" href="<?= site_url('admin/usuarios/' . (int) $m['user_id']) ?>"><?= esc($m['email']) ?></a></p>
                    <?php if ($tab === 'pendientes'): ?>
                        <form action="<?= site_url('admin/imagenes/' . (int) $m['queue_id']) ?>" method="post" class="space-y-2"><?= csrf_field() ?>
                            <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="block_hash" value="1" class="size-4 accent-brand"> Si la bloqueo, impedir que se vuelva a subir</label>
                            <input name="note" class="input" maxlength="480" placeholder="Nota (se informa al usuario si se bloquea)">
                            <div class="grid grid-cols-2 gap-2"><button name="decision" value="approve" class="btn-primary btn-sm"><?= icon('check') ?>Aprobar</button><button name="decision" value="reject" class="btn-outline btn-sm !text-danger"><?= icon('ban') ?>Bloquear</button></div>
                        </form>
                    <?php else: ?><p class="text-xs text-muted">Bloqueada <?= esc(time_ago((string) $m['moderated_at'])) ?></p><?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/imagenes'), 'params' => $params]) ?>
<?= $this->endSection() ?>
