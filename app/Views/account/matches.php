<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php $labels = ['category' => 'Categoría', 'location' => 'Ubicación', 'budget' => 'Presupuesto', 'availability' => 'Disponibilidad', 'requirements' => 'Requisitos']; ?>
<?= component('page_header', ['title' => 'Ofertas que coinciden', 'subtitle' => (string) $request->title, 'breadcrumb' => [['label' => 'Mis solicitudes', 'url' => site_url('cuenta/solicitudes')], ['label' => 'Coincidencias']]]) ?>

<div class="mb-6 rounded-2xl bg-surface-2 p-4 text-sm text-muted"><?= icon('circle-info', 'mr-1') ?>El puntaje compara tu solicitud con cada oferta en cinco dimensiones. Pesos actuales:
    <?php foreach ($weights as $k => $w): ?><span class="ml-1 font-semibold text-fg"><?= esc($labels[$k]) ?> <?= (int) round($w * 100) ?>%</span><?php endforeach; ?></div>

<?php if ($matches === []): ?>
    <?= component('empty_state', ['title' => 'Todavía no hay ofertas que coincidan', 'text' => 'Los profesionales y vendedores que publiquen algo compatible serán avisados de tu solicitud. Revisa de nuevo pronto.', 'icon' => 'bullseye']) ?>
<?php else: ?>
    <div class="space-y-4">
        <?php foreach ($matches as $m): $l = $m['listing']; $score = (int) round($m['score']); $tone = $score >= 85 ? 'bg-success-soft text-success' : ($score >= 65 ? 'bg-warning-soft text-warning' : 'bg-surface-2 text-muted'); ?>
            <article class="card p-5">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
                    <div class="flex size-20 shrink-0 flex-col items-center justify-center rounded-2xl <?= $tone ?>"><span class="text-2xl font-extrabold leading-none"><?= $score ?>%</span><span class="text-[10px] font-bold uppercase">coincide</span></div>
                    <div class="min-w-0 flex-1">
                        <div class="mb-1 flex flex-wrap gap-2"><span class="badge-brand"><?= esc($l->typeEnum()->label()) ?></span><span class="text-xs text-muted"><?= esc(seller_name($l)) ?> · <?= esc($l->raw('commune_name')) ?></span></div>
                        <h2 class="truncate text-base font-bold"><a class="hover:text-brand-ink" href="<?= esc($l->url(), 'attr') ?>"><?= esc((string) $l->title) ?></a></h2>
                        <p class="text-sm font-semibold"><?= esc(price_label($l)) ?></p>
                        <dl class="mt-3 grid grid-cols-2 gap-x-6 gap-y-2 sm:grid-cols-5">
                            <?php foreach ($m['breakdown'] as $k => $v): ?>
                                <div><dt class="text-[11px] font-semibold text-muted"><?= esc($labels[$k]) ?></dt><dd class="flex items-center gap-2"><span class="h-1.5 flex-1 overflow-hidden rounded-full bg-surface-2"><span class="block h-full rounded-full bg-brand" x-data :style="{ width: '<?= (int) $v ?>%' }"></span></span><span class="text-xs font-bold"><?= (int) $v ?></span></dd></div>
                            <?php endforeach; ?>
                        </dl>
                    </div>
                    <div class="flex gap-2 sm:flex-col"><a href="<?= esc($l->url(), 'attr') ?>" class="btn-outline btn-sm">Ver oferta</a>
                        <form action="<?= site_url('cuenta/mensajes/iniciar') ?>" method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $l->user_id ?>"><input type="hidden" name="message" value="<?= esc('Hola, vi tu publicación «' . $l->title . '» y coincide con lo que busco.', 'attr') ?>"><button class="btn-primary btn-sm w-full"><?= icon('comments') ?>Contactar</button></form></div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
