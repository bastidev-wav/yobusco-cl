<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
/** @var \App\Entities\Listing $listing @var \App\Entities\User|null $owner */
$flags = (array) ($listing->moderation_flags ?? []);
$modLabels = ['not_reviewed' => 'Sin revisar', 'approved' => 'Aprobada', 'flagged' => 'Marcada', 'rejected' => 'Rechazada'];
$flagText = static fn ($f): string => is_array($f) ? trim(($f['code'] ?? $f['rule'] ?? '') . (isset($f['detail']) ? ': ' . $f['detail'] : '')) : (string) $f;
?>
<?= component('page_header', ['title' => (string) ($listing->title ?: 'Publicación #' . $listing->id), 'subtitle' => '#' . $listing->id . ' · ' . $listing->typeEnum()->label(), 'breadcrumb' => [['label' => 'Publicaciones', 'url' => site_url('admin/publicaciones')], ['label' => 'Revisión']],
    'actions' => $listing->status === 'published' ? '<a class="btn-outline" target="_blank" rel="noopener" href="' . esc($listing->url(), 'attr') . '">' . icon('arrow-up-right-from-square') . 'Ver en el sitio</a>' : '']) ?>

<div class="grid gap-6 xl:grid-cols-3">
    <div class="space-y-6 xl:col-span-2">
        <section class="card p-6">
            <div class="flex flex-wrap items-center gap-2"><?= component('listing_status', ['status' => $listing->status]) ?><span class="badge-neutral">Moderación: <?= esc($modLabels[$listing->moderation_status] ?? $listing->moderation_status) ?></span><span class="badge-neutral">Riesgo <?= (int) $listing->risk_score ?></span>
                <?php if ($category): ?><span class="badge-brand"><?= esc($category['name']) ?></span><?php endif; ?></div>
            <p class="mt-4 text-2xl font-extrabold"><?= esc(price_label($listing)) ?></p>
            <p class="mt-4 whitespace-pre-line text-sm"><?= esc((string) $listing->description) ?></p>
            <dl class="mt-5 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                <?php foreach ([['Creada', date_es((string) $listing->created_at, true)], ['Publicada', $listing->published_at ? date_es((string) $listing->published_at, true) : '—'], ['Vence', $listing->expires_at ? date_es((string) $listing->expires_at) : '—'], ['Comuna', (string) ($listing->city ?: '—')],
                    ['Visitas', number_es($listing->views_count)], ['Contactos', number_es($listing->contacts_count)], ['Favoritos', number_es($listing->favorites_count)], ['Reportes', number_es($listing->reports_count)]] as [$k, $v]): ?>
                    <div><dt class="text-xs text-muted"><?= $k ?></dt><dd class="font-semibold"><?= esc((string) $v) ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <?php if ($listing->address_private): ?><p class="mt-4 rounded-xl bg-surface-2 p-3 text-xs text-muted"><?= icon('lock') ?> Dirección privada (solo visible para el personal): <?= esc((string) $listing->address_private) ?></p><?php endif; ?>
            <?php if ($attributes !== []): ?><div class="mt-5 flex flex-wrap gap-2"><?php foreach ($attributes as $a): ?><span class="chip"><strong><?= esc($a['attr_key']) ?>:</strong> <?= esc((string) $a['attr_value']) ?></span><?php endforeach; ?></div><?php endif; ?>
        </section>

        <section class="card p-6" aria-labelledby="imgs">
            <h2 id="imgs" class="mb-3 text-base font-bold">Imágenes (<?= count($images) ?>)</h2>
            <?php if ($images === []): ?><p class="text-sm text-muted">Sin imágenes.</p><?php else: ?>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4"><?php foreach ($images as $im): $bad = in_array($im['moderation_status'], ['blocked', 'manual_review'], true); ?>
                    <figure class="overflow-hidden rounded-xl border <?= $bad ? 'border-danger' : 'border-line' ?>"><a href="<?= site_url('media/' . $im['uuid'] . '/large') ?>" target="_blank" rel="noopener"><img src="<?= esc(media_url($im['uuid'], 'thumb'), 'attr') ?>" alt="Imagen de la publicación" class="aspect-square w-full object-cover" loading="lazy"></a>
                        <figcaption class="flex items-center justify-between p-2 text-[11px]"><span class="<?= $bad ? 'font-bold text-danger' : 'text-muted' ?>"><?= esc($im['moderation_status']) ?></span><?php if ($im['is_primary']): ?><span class="badge-brand">Principal</span><?php endif; ?></figcaption></figure>
                <?php endforeach; ?></div><?php endif; ?>
        </section>

        <?php if ($queue !== [] || $reports !== []): ?>
        <section class="card p-6" aria-labelledby="hist">
            <h2 id="hist" class="mb-3 text-base font-bold">Historial de revisión y reportes</h2>
            <ul class="divide-y divide-line text-sm">
                <?php foreach ($queue as $q): ?><li class="py-2"><span class="font-semibold"><?= esc($q['reason']) ?></span> <span class="badge-neutral ml-1"><?= esc($q['status']) ?></span><span class="badge-neutral ml-1"><?= esc($q['severity']) ?></span><span class="block text-xs text-muted"><?= esc($q['source']) ?> · <?= esc(time_ago($q['created_at'])) ?><?= $q['decision_note'] ? ' · ' . esc($q['decision_note']) : '' ?></span></li><?php endforeach; ?>
                <?php foreach ($reports as $r): ?><li class="py-2"><span class="font-semibold text-danger"><?= icon('flag') ?> <?= esc(\App\Services\ReportService::REASONS[$r['reason']] ?? $r['reason']) ?></span> <span class="badge-neutral ml-1"><?= esc($r['status']) ?></span><span class="block text-xs text-muted"><?= esc(time_ago($r['created_at'])) ?><?= $r['details'] ? ' · ' . esc(mb_substr((string) $r['details'], 0, 200)) : '' ?></span></li><?php endforeach; ?>
            </ul>
        </section>
        <?php endif; ?>
    </div>

    <div class="space-y-6">
        <section class="card p-5">
            <h2 class="mb-3 text-base font-bold">Autor</h2>
            <?php if ($owner): ?><div class="flex items-center gap-3"><?= component('avatar', ['name' => $owner->fullName(), 'size' => 'md']) ?><div class="min-w-0"><a class="block truncate font-bold hover:text-brand-ink" href="<?= site_url('admin/usuarios/' . $owner->id) ?>"><?= esc($owner->fullName()) ?></a><span class="block truncate text-xs text-muted"><?= esc($owner->email) ?></span></div></div>
                <div class="mt-3"><?= component('verified_badges', ['badges' => ['email' => $owner->isEmailVerified(), 'phone' => $owner->isPhoneVerified(), 'identity' => $owner->isIdentityVerified()]]) ?></div><?php endif; ?>
        </section>

        <?php if ($flags !== []): ?><section class="card p-5"><h2 class="mb-3 text-base font-bold">Señales detectadas</h2><ul class="space-y-1.5 text-sm"><?php foreach ($flags as $f): ?><li class="flex gap-2"><span class="text-warning"><?= icon('triangle-exclamation') ?></span><span><?= esc($flagText($f)) ?></span></li><?php endforeach; ?></ul>
            <?php if ($listing->moderation_score !== null): ?><p class="mt-3 text-xs text-muted">Puntaje de moderación: <?= esc((string) $listing->moderation_score) ?></p><?php endif; ?></section><?php endif; ?>
        <?php if ($listing->rejection_reason): ?><section class="card border-danger/40 p-5"><h2 class="mb-1 text-base font-bold text-danger">Motivo de rechazo</h2><p class="text-sm"><?= esc($listing->rejection_reason) ?></p></section><?php endif; ?>

        <?php if ($canModerate): ?>
        <section class="card space-y-4 p-5" aria-labelledby="acts">
            <h2 id="acts" class="text-base font-bold">Acciones</h2>
            <?php if (in_array($listing->status, ['pending', 'rejected', 'paused'], true)): ?>
                <form action="<?= site_url('admin/publicaciones/' . $listing->id . '/aprobar') ?>" method="post"><?= csrf_field() ?><button class="btn-primary w-full"><?= icon('check') ?>Aprobar y publicar</button></form>
            <?php endif; ?>
            <?php if (! in_array($listing->status, ['rejected', 'deleted'], true)): ?>
                <form action="<?= site_url('admin/publicaciones/' . $listing->id . '/rechazar') ?>" method="post" class="space-y-2" x-data="confirmForm('¿Rechazar esta publicación?')" @submit="submit($event)"><?= csrf_field() ?>
                    <label class="label" for="rej">Motivo del rechazo (visible para el usuario)</label><textarea id="rej" name="reason" rows="3" maxlength="480" class="textarea" required></textarea>
                    <button class="btn-outline w-full !text-danger"><?= icon('xmark') ?>Rechazar</button></form>
            <?php endif; ?>
            <?php if ($listing->status === 'published'): ?>
                <form action="<?= site_url('admin/publicaciones/' . $listing->id . '/pausar') ?>" method="post"><?= csrf_field() ?><input type="hidden" name="reason" value="Pausada por moderación"><button class="btn-outline w-full"><?= icon('pause') ?>Pausar</button></form>
            <?php endif; ?>
            <form action="<?= site_url('admin/publicaciones/' . $listing->id . '/eliminar') ?>" method="post" x-data="confirmForm('¿Eliminar definitivamente esta publicación? Esta acción queda auditada.')" @submit="submit($event)"><?= csrf_field() ?><input type="hidden" name="reason" value="Eliminada por el personal"><button class="btn-ghost w-full !text-danger"><?= icon('trash') ?>Eliminar</button></form>
        </section>
        <?php endif; ?>

        <?php if ($audit !== []): ?><section class="card p-5"><h2 class="mb-3 text-base font-bold">Auditoría</h2><ul class="space-y-2 text-xs"><?php foreach ($audit as $a): ?><li><span class="font-semibold"><?= esc($a['action']) ?></span><span class="block text-muted"><?= $a['actor_id'] ? 'Usuario #' . (int) $a['actor_id'] : 'Sistema' ?> · <?= esc(time_ago($a['created_at'])) ?></span></li><?php endforeach; ?></ul></section><?php endif; ?>
    </div>
</div>
<?= $this->endSection() ?>
