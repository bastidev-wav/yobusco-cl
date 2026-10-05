<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$options = [
    ['PRODUCT', 'box-open', 'Vender o permutar un producto', 'Cosas nuevas o usadas, vehículos y más.', 'Gratis'],
    ['SERVICE', 'screwdriver-wrench', 'Ofrecer un servicio', 'Tu oficio o profesión: gasfíter, fotógrafo, abogado…', 'Gratis'],
    ['REQUEST', 'magnifying-glass-location', 'Estoy buscando…', 'Cuéntanos qué necesitas y recibe cotizaciones.', 'No consume tu cupo'],
    ['PROPERTY', 'house', 'Vender o arrendar una propiedad', 'Casas, departamentos, terrenos, oficinas y más.', 'Gratis'],
    ['JOB', 'briefcase', 'Publicar una oferta de trabajo', 'Encuentra a la persona ideal para tu equipo.', 'Gratis'],
    ['BUSINESS', 'store', 'Dar a conocer mi negocio', 'Una ficha para que te encuentren cerca.', 'Gratis'],
    ['OTHER', 'shapes', 'Otra cosa', 'Algo que no encaja en las opciones anteriores.', 'Gratis'],
];
?>
<div class="container-app max-w-5xl py-10">
    <header class="mb-8 text-center">
        <p class="text-sm font-bold text-brand-ink">Paso 1</p>
        <h1 class="text-3xl font-extrabold tracking-tight sm:text-4xl">¿Qué quieres publicar?</h1>
        <p class="mt-2 text-muted">Elige una opción. Te guiaremos paso a paso y puedes guardar un borrador cuando quieras.</p>
    </header>

    <?php if (! $gate->allowed): ?>
        <div class="mb-6 rounded-2xl border border-warning/40 bg-warning-soft p-4 text-sm" role="status">
            <p class="font-bold"><?= icon('triangle-exclamation') ?> Alcanzaste el límite de publicaciones activas de tu plan.</p>
            <p class="mt-1 text-muted">Las <strong>solicitudes</strong> no consumen tu cupo. Para publicar más productos o servicios, <a class="font-semibold text-brand-ink underline" href="<?= site_url('planes') ?>">mejora tu plan</a> o pausa alguna publicación.</p>
        </div>
    <?php endif; ?>

    <div class="grid gap-4 sm:grid-cols-2">
        <?php foreach ($options as [$type, $ic, $title, $desc, $tag]):
            $isRequest = $type === 'REQUEST';
            $disabled  = ! $gate->allowed && ! $isRequest; ?>
            <form action="<?= site_url('publicar') ?>" method="post"><?= csrf_field() ?>
                <input type="hidden" name="type" value="<?= $type ?>">
                <?php if ($isRequest): ?><input type="hidden" name="q" value="<?= esc($q, 'attr') ?>"><input type="hidden" name="busqueda" value="<?= (int) $searchLog ?>"><?php endif; ?>
                <button type="submit" <?= $disabled ? 'disabled' : '' ?> class="card group flex h-full w-full items-start gap-4 p-5 text-left transition-all hover:-translate-y-0.5 hover:border-brand hover:shadow-pop disabled:cursor-not-allowed disabled:opacity-50 <?= $preselected === $type || ($preselected === 'PROPERTY_SALE' && $type === 'PROPERTY') ? 'border-brand ring-2 ring-brand/30' : '' ?>">
                    <span class="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-brand-soft text-2xl text-brand-ink transition-colors group-hover:bg-brand group-hover:text-on-brand"><?= icon($ic) ?></span>
                    <span class="min-w-0 flex-1"><span class="block text-base font-extrabold"><?= esc($title) ?></span><span class="mt-1 block text-sm text-muted"><?= esc($desc) ?></span><span class="mt-2 inline-block text-xs font-bold text-success"><?= esc($tag) ?></span></span>
                    <span class="mt-1 text-muted"><?= icon('chevron-right') ?></span>
                </button>
            </form>
        <?php endforeach; ?>
    </div>

    <?php if ($drafts !== []): ?>
        <section class="mt-10">
            <h2 class="mb-3 text-base font-bold">O continúa un borrador</h2>
            <ul class="card divide-y divide-line">
                <?php foreach ($drafts as $d): ?>
                    <li class="flex items-center justify-between gap-3 p-4"><div class="min-w-0"><p class="truncate text-sm font-semibold"><?= esc($d->title ?: 'Borrador sin título') ?></p><p class="text-xs text-muted"><?= esc(\App\Enums\ListingType::from($d->type)->label()) ?> · editado <?= esc(time_ago($d->raw('updated_at'))) ?></p></div><a href="<?= esc($d->editUrl(), 'attr') ?>" class="btn-outline btn-sm">Continuar</a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
