<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
/** @var list<array<string,mixed>> $listings $media $appeals */
$appealStatus = ['pending' => ['En revisión', 'badge-warning'], 'accepted' => ['Aceptada', 'badge-success'], 'rejected' => ['Rechazada', 'badge-danger']];
$appealed = [];
foreach ($appeals as $a) {
    if ($a['status'] === 'pending') {
        $appealed[$a['item_type'] . ':' . $a['item_id']] = true;
    }
}
$appealForm = static function (string $type, int $id) use ($appealed): string {
    if (isset($appealed[$type . ':' . $id])) {
        return '<span class="badge-warning">' . icon('hourglass-half', 'text-[0.7em]') . 'Apelación en revisión</span>';
    }

    return '<div x-data="{ open: false }"><button type="button" class="btn-outline btn-sm" @click="open = !open" x-show="!open">' . icon('scale-balanced') . 'Apelar</button>'
        . '<form x-cloak x-show="open" x-transition action="' . site_url('cuenta/apelaciones') . '" method="post" class="mt-3 space-y-3 rounded-xl bg-surface-2 p-4">' . csrf_field()
        . '<input type="hidden" name="item_type" value="' . esc($type, 'attr') . '"><input type="hidden" name="item_id" value="' . $id . '">'
        . '<label class="label" for="ap_' . $type . $id . '">Cuéntanos por qué crees que se cometió un error</label>'
        . '<textarea id="ap_' . $type . $id . '" name="message" rows="3" minlength="20" maxlength="1500" class="textarea" required></textarea>'
        . '<div class="flex justify-end gap-2"><button type="button" class="btn-ghost btn-sm" @click="open = false">Cancelar</button><button class="btn-primary btn-sm">Enviar apelación</button></div></form></div>';
};
?>
<?= component('page_header', ['title' => 'Moderación y apelaciones', 'subtitle' => 'Si algo de tu cuenta fue rechazado u ocultado, aquí puedes ver el motivo y pedir una nueva revisión.']) ?>

<div class="mb-6 rounded-2xl bg-surface-2 p-4 text-sm text-muted"><?= icon('scale-balanced', 'mr-1') ?>Moderamos con revisión automática y humana para mantener un marketplace seguro. Lee nuestras <a class="font-semibold underline" href="<?= site_url('moderacion') ?>">políticas de moderación</a>. Un moderador revisa cada apelación.</div>

<section class="mb-8" aria-labelledby="pubs">
    <h2 id="pubs" class="mb-3 text-base font-bold">Publicaciones rechazadas o en revisión</h2>
    <?php if ($listings === []): ?><p class="rounded-2xl border border-dashed border-line-strong p-6 text-center text-sm text-muted"><?= icon('circle-check', 'text-success') ?> No tienes publicaciones con observaciones.</p>
    <?php else: ?><div class="space-y-3"><?php foreach ($listings as $l): ?>
        <article class="card p-5"><div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0"><div class="mb-1 flex items-center gap-2"><?= component('listing_status', ['status' => $l['status']]) ?><span class="text-xs text-muted"><?= esc(time_ago($l['updated_at'])) ?></span></div>
                <h3 class="truncate font-bold"><?= esc($l['title']) ?></h3>
                <?php if ($l['status'] === 'rejected'): ?><p class="mt-1 text-sm text-danger"><strong>Motivo:</strong> <?= esc((string) ($l['rejection_reason'] ?: 'No cumple nuestras políticas de publicación.')) ?></p>
                <?php else: ?><p class="mt-1 text-sm text-muted">Un moderador la está revisando. No necesitas hacer nada.</p><?php endif; ?></div>
            <div class="shrink-0 space-y-2"><a href="<?= site_url('publicar/' . (int) $l['id']) ?>" class="btn-ghost btn-sm"><?= icon('pen') ?>Editar</a><?php if ($l['status'] === 'rejected'): ?><?= $appealForm('listing', (int) $l['id']) ?><?php endif; ?></div>
        </div></article>
    <?php endforeach; ?></div><?php endif; ?>
</section>

<section class="mb-8" aria-labelledby="imgs">
    <h2 id="imgs" class="mb-3 text-base font-bold">Imágenes bloqueadas o en revisión</h2>
    <?php if ($media === []): ?><p class="rounded-2xl border border-dashed border-line-strong p-6 text-center text-sm text-muted"><?= icon('circle-check', 'text-success') ?> Ninguna imagen tiene observaciones.</p>
    <?php else: ?><ul class="space-y-3"><?php foreach ($media as $m): ?>
        <li class="card flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between"><div class="flex items-center gap-3"><span class="flex size-11 items-center justify-center rounded-xl bg-surface-2 text-muted"><?= icon('image') ?></span>
            <div><p class="text-sm font-semibold"><?= esc($m['original_name']) ?></p><p class="text-xs <?= $m['moderation_status'] === 'blocked' ? 'text-danger' : 'text-warning' ?>"><?= $m['moderation_status'] === 'blocked' ? 'Bloqueada por incumplir las políticas' : 'En revisión manual' ?><?php if ($m['moderated_at']): ?> · <?= esc(time_ago($m['moderated_at'])) ?><?php endif; ?></p></div></div>
            <?php if ($m['moderation_status'] === 'blocked'): ?><div><?= $appealForm('media', (int) $m['id']) ?></div><?php endif; ?></li>
    <?php endforeach; ?></ul><?php endif; ?>
</section>

<section aria-labelledby="hist">
    <h2 id="hist" class="mb-3 text-base font-bold">Mis apelaciones</h2>
    <?php if ($appeals === []): ?><p class="rounded-2xl border border-dashed border-line-strong p-6 text-center text-sm text-muted">Todavía no has enviado apelaciones.</p>
    <?php else: ?><div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table"><thead><tr><th>Fecha</th><th>Contenido</th><th>Estado</th><th>Respuesta</th></tr></thead>
        <tbody><?php foreach ($appeals as $a): [$sl, $sc] = $appealStatus[$a['status']] ?? [$a['status'], 'badge-neutral']; ?>
            <tr><td class="whitespace-nowrap"><?= esc(date_es($a['created_at'])) ?></td><td><?= $a['item_type'] === 'listing' ? 'Publicación' : ($a['item_type'] === 'media' ? 'Imagen' : 'Cuenta') ?> #<?= (int) $a['item_id'] ?></td><td><span class="<?= $sc ?>"><?= esc($sl) ?></span></td><td class="max-w-sm text-sm text-muted"><?= esc((string) ($a['response'] ?: '—')) ?></td></tr>
        <?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?= $this->endSection() ?>
