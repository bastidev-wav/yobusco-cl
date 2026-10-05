<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?= component('page_header', ['title' => 'Mis solicitudes', 'subtitle' => 'Lo que estás buscando y las propuestas que recibes.', 'actions' => '<a href="' . site_url('publicar') . '?tipo=REQUEST" class="btn-primary">' . icon('plus') . 'Nueva solicitud</a>']) ?>

<?php if ($requests === []): ?>
    <?= component('empty_state', ['title' => 'Aún no has publicado solicitudes', 'text' => 'Cuéntanos qué necesitas y recibe cotizaciones de profesionales y empresas. No consume tu cupo de publicaciones.', 'icon' => 'magnifying-glass-location', 'actionLabel' => 'Publicar una solicitud', 'actionHref' => site_url('publicar') . '?tipo=REQUEST']) ?>
<?php else: ?>
    <div class="space-y-4">
        <?php foreach ($requests as $l): $state = $l->raw('request_state') ?: 'open'; ?>
            <article class="card flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <div class="mb-1 flex flex-wrap items-center gap-2"><?= component('listing_status', ['status' => $l->status]) ?>
                        <?php if ($state !== 'open'): ?><span class="badge-info"><?= esc(['in_progress' => 'En curso', 'fulfilled' => 'Resuelta', 'cancelled' => 'Cancelada'][$state] ?? $state) ?></span><?php endif; ?></div>
                    <h2 class="truncate text-base font-bold"><?= esc($l->title ?: 'Sin título') ?></h2>
                    <p class="mt-1 text-sm text-muted"><?= esc(price_label($l)) ?> · <?= esc($l->raw('commune_name') ?: '') ?> · <?= plural_es((int) $l->quotes_count, 'cotización', 'cotizaciones') ?></p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <?php if ($l->status === 'draft'): ?><a href="<?= esc($l->editUrl(), 'attr') ?>" class="btn-primary btn-sm">Continuar</a>
                    <?php else: ?>
                        <a href="<?= site_url('cuenta/solicitudes/' . $l->id . '/cotizaciones') ?>" class="btn-primary btn-sm"><?= icon('file-invoice-dollar') ?>Cotizaciones<?php if ((int) $l->quotes_count > 0): ?> <span class="badge-solid !bg-on-brand !text-brand"><?= (int) $l->quotes_count ?></span><?php endif; ?></a>
                        <a href="<?= site_url('cuenta/solicitudes/' . $l->id . '/coincidencias') ?>" class="btn-outline btn-sm"><?= icon('bullseye') ?>Coincidencias</a>
                        <a href="<?= esc($l->url(), 'attr') ?>" class="btn-ghost btn-sm">Ver</a>
                    <?php endif; ?>
                    <a href="<?= esc($l->editUrl(), 'attr') ?>" class="btn-ghost btn-sm"><?= icon('pen') ?></a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
