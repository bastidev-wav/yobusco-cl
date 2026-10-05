<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?= component('page_header', ['title' => 'Mis publicaciones', 'subtitle' => $gate->limit === null ? 'Plan ' . $plan->name . ': publicaciones ilimitadas.' : 'Plan ' . $plan->name . ': ' . (int) $gate->used . ' de ' . (int) $gate->limit . ' publicaciones activas usadas.',
    'actions' => '<a href="' . site_url('publicar') . '" class="btn-primary">' . icon('plus') . 'Publicar</a>']) ?>

<?= component('tabs', ['items' => $tabs]) ?>

<div class="mt-6 space-y-4">
    <?php if ($listings === []): ?>
        <?= component('empty_state', ['title' => 'No hay publicaciones en esta sección', 'text' => $tab === 'activas' ? 'Publica tu primer aviso gratis: producto, servicio, propiedad o una solicitud.' : 'Cuando tengas publicaciones en este estado aparecerán aquí.', 'icon' => 'tags', 'actionLabel' => 'Publicar', 'actionHref' => site_url('publicar')]) ?>
    <?php endif; ?>

    <?php foreach ($listings as $l):
        $type = $l->typeEnum();
        $isRequest = $l->isRequest(); ?>
        <article class="card flex flex-col gap-4 p-4 sm:flex-row sm:items-center" x-data="modal">
            <div class="relative aspect-[4/3] w-full shrink-0 overflow-hidden rounded-2xl bg-surface-2 sm:w-40">
                <img src="<?= esc(media_url($l->raw('cover_uuid'), 'thumb', $l->isProperty() ? 'property' : 'listing'), 'attr') ?>" alt="" class="size-full object-cover" loading="lazy">
            </div>
            <div class="min-w-0 flex-1">
                <div class="mb-1 flex flex-wrap items-center gap-2"><?= component('listing_status', ['status' => $l->status]) ?><span class="badge-neutral"><?= icon($type->icon(), 'text-[0.7em]') ?><?= esc($type->label()) ?></span>
                    <?php if ($l->isFeatured() || $l->isPromoted()): ?><span class="badge-solid">Destacada</span><?php endif; ?></div>
                <h2 class="truncate text-base font-bold"><?= esc($l->title ?: 'Borrador sin título') ?></h2>
                <p class="text-sm font-semibold"><?= $l->price !== null || $isRequest ? esc(price_label($l)) : '' ?></p>
                <p class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted">
                    <span><?= icon('eye') ?> <?= number_es($l->views_count) ?> visitas</span><span><?= icon('heart') ?> <?= number_es($l->favorites_count) ?></span>
                    <span><?= icon('comments') ?> <?= number_es($l->contacts_count) ?> contactos</span><?php if ($isRequest): ?><span><?= icon('file-invoice-dollar') ?> <?= (int) $l->quotes_count ?> cotizaciones</span><?php endif; ?>
                    <?php if ($l->isPublished() && $l->daysLeft() !== null): ?><span><?= icon('hourglass-half') ?> <?= (int) $l->daysLeft() ?> días restantes</span><?php endif; ?>
                </p>
                <?php if ($l->status === 'rejected' && $l->raw('rejection_reason')): ?><p class="mt-2 rounded-lg bg-danger-soft px-3 py-2 text-xs text-danger"><?= esc((string) $l->raw('rejection_reason')) ?></p><?php endif; ?>
            </div>

            <div class="flex flex-wrap gap-2 sm:w-52 sm:flex-col sm:items-stretch">
                <?php if ($l->status === 'draft' || $l->status === 'rejected'): ?>
                    <a href="<?= esc($l->editUrl(), 'attr') ?>" class="btn-primary btn-sm"><?= icon('pen') ?><?= $l->status === 'draft' ? 'Continuar' : 'Editar' ?></a>
                <?php else: ?>
                    <a href="<?= esc($l->url(), 'attr') ?>" class="btn-outline btn-sm"><?= icon('eye') ?>Ver</a>
                    <a href="<?= esc($l->editUrl(), 'attr') ?>" class="btn-outline btn-sm"><?= icon('pen') ?>Editar</a>
                <?php endif; ?>
                <?php if ($l->isPublished()): ?>
                    <?php if ($isRequest): ?><a href="<?= site_url('cuenta/solicitudes/' . $l->id . '/cotizaciones') ?>" class="btn-soft btn-sm"><?= icon('file-invoice-dollar') ?>Cotizaciones</a>
                    <?php else: ?><a href="<?= site_url('cuenta/publicaciones/' . $l->id . '/destacar') ?>" class="btn-soft btn-sm"><?= icon('star') ?>Destacar</a><?php endif; ?>
                    <a href="<?= site_url('cuenta/publicaciones/' . $l->id . '/estadisticas') ?>" class="btn-ghost btn-sm"><?= icon('chart-line') ?>Estadísticas</a>
                <?php endif; ?>

                <div class="relative" x-data="dropdown" @click.outside="close()">
                    <button type="button" class="btn-ghost btn-sm w-full" @click="toggle()" :aria-expanded="open"><?= icon('ellipsis') ?>Más</button>
                    <div x-cloak x-show="open" x-transition class="absolute bottom-full right-0 z-20 mb-2 w-52 rounded-2xl border border-line bg-surface p-1.5 shadow-pop">
                        <?php foreach ([['pausar', 'pause', 'Pausar', $l->isPublished()], ['reanudar', 'play', 'Reanudar', $l->status === 'paused'], ['renovar', 'rotate', 'Renovar vigencia', in_array($l->status, ['expired', 'published', 'paused'], true)]] as [$act, $ic, $label, $show]): if (! $show) { continue; } ?>
                            <form action="<?= site_url('cuenta/publicaciones/' . $l->id . '/' . $act) ?>" method="post"><?= csrf_field() ?><button class="side-link w-full text-left"><?= icon($ic, 'w-4 text-center') ?><?= $label ?></button></form>
                        <?php endforeach; ?>
                        <?php if (in_array($l->status, ['published', 'paused'], true) && ! $isRequest): ?>
                            <button type="button" class="side-link w-full text-left" x-data @click="$dispatch('close-listing', { id: <?= $l->id ?> })"><?= icon('handshake', 'w-4 text-center') ?>Marcar como <?= $l->type === 'PROPERTY_RENT' ? 'arrendada' : 'vendida' ?></button>
                        <?php endif; ?>
                        <form action="<?= site_url('cuenta/publicaciones/' . $l->id . '/eliminar') ?>" method="post" x-data="confirmForm('¿Eliminar esta publicación? Dejará de estar visible.')" @submit="submit($event)"><?= csrf_field() ?><button class="side-link w-full text-left !text-danger"><?= icon('trash', 'w-4 text-center') ?>Eliminar</button></form>
                    </div>
                </div>
            </div>

            <!-- Cerrar publicación indicando la contraparte -->
            <?php if (in_array($l->status, ['published', 'paused'], true) && ! $isRequest): ?>
                <div x-data="{ show: false }" @close-listing.window="if ($event.detail.id === <?= $l->id ?>) show = true" @keydown.escape.window="show = false">
                    <template x-teleport="body">
                        <div x-cloak x-show="show" class="fixed inset-0 z-[70] flex items-end justify-center sm:items-center sm:p-6" role="dialog" aria-modal="true">
                            <div class="absolute inset-0 bg-black/60" @click="show = false"></div>
                            <form action="<?= site_url('cuenta/publicaciones/' . $l->id . '/cerrar') ?>" method="post" class="relative w-full max-w-md rounded-t-3xl bg-surface p-6 shadow-pop sm:rounded-3xl"><?= csrf_field() ?>
                                <h2 class="text-lg font-bold">Marcar como <?= $l->type === 'PROPERTY_RENT' ? 'arrendada' : 'vendida' ?></h2>
                                <p class="mt-1 text-sm text-muted">Si lo concretaste con alguien de YoBusco, selecciónalo: así podrán calificarse mutuamente y construir reputación.</p>
                                <label class="label mt-4" for="buyer<?= $l->id ?>">¿Con quién lo concretaste?</label>
                                <select id="buyer<?= $l->id ?>" name="buyer_id" class="select"><option value="">Fuera de YoBusco / prefiero no indicarlo</option><?php foreach ($partners[$l->id] ?? [] as $p): ?><option value="<?= (int) $p['id'] ?>"><?= esc($p['name']) ?></option><?php endforeach; ?></select>
                                <div class="mt-5 flex justify-end gap-2"><button type="button" class="btn-ghost" @click="show = false">Cancelar</button><button class="btn-primary">Confirmar</button></div>
                            </form>
                        </div>
                    </template>
                </div>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>

    <?= component('pagination', ['page' => $page, 'pages' => $pages, 'baseUrl' => site_url('cuenta/publicaciones'), 'params' => ['estado' => $tab]]) ?>
</div>
<?= $this->endSection() ?>
