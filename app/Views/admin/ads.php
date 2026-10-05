<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
$statusBadge = ['draft' => ['Borrador', 'badge-neutral'], 'active' => ['Activo', 'badge-success'], 'paused' => ['Pausado', 'badge-warning'], 'ended' => ['Finalizado', 'badge-neutral']];
$tabs = ['' => 'Todos'] + array_map(static fn (array $b): string => $b[0], $statusBadge);
$items = []; foreach ($tabs as $k => $l) { $items[] = ['label' => $l, 'url' => site_url('admin/anuncios') . ($k !== '' ? '?estado=' . $k : ''), 'active' => $status === (string) $k]; }
$form = static function (array $ad, string $uid) use ($slots): string {
    $v = static fn (string $k, $d = '') => esc((string) ($ad[$k] ?? $d), 'attr');
    ob_start(); ?>
    <form action="<?= site_url('admin/anuncios') ?>" method="post" enctype="multipart/form-data" class="grid gap-4 rounded-2xl bg-surface-2 p-4 sm:grid-cols-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($ad['id'] ?? 0) ?>">
        <div><label class="label" for="at_<?= $uid ?>">Título (interno)</label><input id="at_<?= $uid ?>" name="title" class="input" maxlength="160" value="<?= $v('title') ?>" required></div>
        <div><label class="label" for="aa_<?= $uid ?>">Anunciante</label><input id="aa_<?= $uid ?>" name="advertiser" class="input" maxlength="160" value="<?= $v('advertiser') ?>"></div>
        <div><label class="label" for="as_<?= $uid ?>">Ubicación</label><select id="as_<?= $uid ?>" name="slot" class="select"><?php foreach ($slots as $k => $l): ?><option value="<?= $k ?>" <?= selected($k, $ad['slot'] ?? 'home_banner') ?>><?= esc($l) ?></option><?php endforeach; ?></select></div>
        <div><label class="label" for="au_<?= $uid ?>">URL de destino (https)</label><input id="au_<?= $uid ?>" name="target_url" type="url" class="input" maxlength="255" value="<?= $v('target_url') ?>" placeholder="https://" required></div>
        <div><label class="label" for="ax_<?= $uid ?>">Texto alternativo</label><input id="ax_<?= $uid ?>" name="alt_text" class="input" maxlength="160" value="<?= $v('alt_text') ?>"></div>
        <div><label class="label" for="ai_<?= $uid ?>">Imagen <?= empty($ad['id']) ? '' : '(opcional: reemplaza la actual)' ?></label><input id="ai_<?= $uid ?>" type="file" name="image" accept="image/jpeg,image/png,image/webp" class="input" <?= empty($ad['id']) ? 'required' : '' ?>></div>
        <div><label class="label" for="ad_<?= $uid ?>">Desde</label><input id="ad_<?= $uid ?>" name="starts_at" type="date" class="input" value="<?= esc(! empty($ad['starts_at']) ? substr($ad['starts_at'], 0, 10) : '', 'attr') ?>"></div>
        <div><label class="label" for="ah_<?= $uid ?>">Hasta</label><input id="ah_<?= $uid ?>" name="ends_at" type="date" class="input" value="<?= esc(! empty($ad['ends_at']) ? substr($ad['ends_at'], 0, 10) : '', 'attr') ?>"></div>
        <div class="flex justify-end sm:col-span-2"><button class="btn-primary btn-sm">Guardar anuncio</button></div>
    </form>
    <?php return (string) ob_get_clean();
};
?>
<?= component('page_header', ['title' => 'Anuncios', 'subtitle' => number_es($total) . ' anuncios', 'actions' => '<button type="button" class="btn-primary" @click="$dispatch(\'new-ad\')">' . icon('plus') . 'Nuevo anuncio</button>']) ?>

<?php if (! $enabled): ?><p class="mb-5 rounded-2xl bg-warning-soft p-4 text-sm text-warning"><?= icon('circle-info') ?> Los anuncios están <strong>desactivados</strong> globalmente: no se mostrará ninguno hasta que los habilites en <a class="font-bold underline" href="<?= site_url('admin/configuracion?seccion=ads') ?>">Configuración → Publicidad</a>.</p><?php endif; ?>

<div x-data="{ show: false }" @new-ad.window="show = !show" x-cloak x-show="show" x-transition class="mb-6"><div class="card p-5"><h2 class="mb-3 text-base font-bold">Nuevo anuncio</h2><?= $form([], 'new') ?></div></div>
<div class="mb-5"><?= component('tabs', ['items' => $items]) ?></div>

<?php if ($rows === []): ?><?= component('empty_state', ['title' => 'Sin anuncios', 'text' => 'Crea un banner propio para promocionar un servicio o una alianza.', 'icon' => 'rectangle-ad']) ?>
<?php else: ?>
    <div class="grid gap-4 lg:grid-cols-2"><?php foreach ($rows as $a): [$sl, $sc] = $statusBadge[$a['status']] ?? [$a['status'], 'badge-neutral']; $ctr = $a['impressions'] > 0 ? round($a['clicks'] / $a['impressions'] * 100, 2) : 0; ?>
        <article class="card overflow-hidden" x-data="{ edit: false }">
            <?php if ($a['image_uuid']): ?><img src="<?= esc(media_url($a['image_uuid'], 'medium'), 'attr') ?>" alt="<?= esc((string) $a['alt_text'], 'attr') ?>" class="aspect-[16/5] w-full bg-surface-2 object-cover" loading="lazy"><?php endif; ?>
            <div class="space-y-3 p-5">
                <div class="flex flex-wrap items-center gap-2"><span class="<?= $sc ?>"><?= $sl ?></span><span class="badge-neutral"><?= esc($slots[$a['slot']] ?? $a['slot']) ?></span><?php if ($a['image_status'] && ! in_array($a['image_status'], ['safe', 'suspicious'], true)): ?><span class="badge-warning">Imagen: <?= esc($a['image_status']) ?></span><?php endif; ?></div>
                <h2 class="font-bold"><?= esc($a['title']) ?> <span class="text-sm font-normal text-muted"><?= esc((string) $a['advertiser']) ?></span></h2>
                <p class="truncate text-xs text-muted"><?= esc($a['target_url']) ?></p>
                <p class="text-xs text-muted"><?= $a['starts_at'] ? esc(date_es($a['starts_at'])) : 'Sin inicio' ?> → <?= $a['ends_at'] ? esc(date_es($a['ends_at'])) : 'Sin fin' ?> · <?= number_es($a['impressions']) ?> impresiones · <?= number_es($a['clicks']) ?> clics (CTR <?= $ctr ?>%)</p>
                <div class="flex flex-wrap gap-2">
                    <?php if ($a['status'] !== 'active'): ?><form action="<?= site_url('admin/anuncios/' . (int) $a['id'] . '/activar') ?>" method="post"><?= csrf_field() ?><button class="btn-primary btn-sm">Activar</button></form><?php else: ?><form action="<?= site_url('admin/anuncios/' . (int) $a['id'] . '/pausar') ?>" method="post"><?= csrf_field() ?><button class="btn-outline btn-sm">Pausar</button></form><?php endif; ?>
                    <button type="button" class="btn-ghost btn-sm" @click="edit = !edit">Editar</button>
                    <form action="<?= site_url('admin/anuncios/' . (int) $a['id'] . '/eliminar') ?>" method="post" x-data="confirmForm('¿Eliminar este anuncio?')" @submit="submit($event)"><?= csrf_field() ?><button class="btn-ghost btn-sm !text-danger">Eliminar</button></form>
                </div>
                <div x-cloak x-show="edit" x-transition><?= $form($a, (string) $a['id']) ?></div>
            </div>
        </article>
    <?php endforeach; ?></div>
    <?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('admin/anuncios'), 'params' => $params]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
