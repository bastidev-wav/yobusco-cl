<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$examples = [
    ['Casa en arriendo en Concepción', 'casa en arriendo en Concepción'],
    ['Fotógrafo para matrimonio', 'fotógrafo para matrimonio en Concepción'],
    ['Departamento en venta en Santiago', 'departamento en venta en Santiago'],
    ['Notebook usado hasta 400 mil', 'notebook hasta 400 mil'],
    ['Electricista en Viña del Mar', 'electricista en Viña del Mar'],
];
?>

<!-- ===== Hero ===== -->
<section class="hero-glow relative overflow-hidden border-b border-line">
    <div class="container-app py-14 text-center sm:py-20 lg:py-24">
        <span class="badge-brand mb-5 inline-flex px-3 py-1 text-xs"><?= icon('bolt') ?><?= esc((string) setting('site.tagline')) ?></span>
        <h1 class="mx-auto max-w-4xl text-balance text-4xl font-extrabold leading-[1.05] tracking-tight sm:text-5xl lg:text-6xl">
            ¿Qué estás <span class="text-brand-ink">buscando</span>?
        </h1>
        <p class="mx-auto mt-5 max-w-2xl text-balance text-base text-muted sm:text-lg"><?= esc((string) setting('site.proposition')) ?></p>

        <div class="mx-auto mt-9 max-w-3xl"><?= component('search_bar', ['size' => 'lg', 'id' => 'hero']) ?></div>

        <div class="mx-auto mt-5 flex max-w-3xl flex-wrap items-center justify-center gap-2 text-sm">
            <span class="text-muted">Prueba con:</span>
            <?php foreach ($examples as [$label, $q]): ?>
                <a href="<?= site_url('buscar') . '?' . http_build_query(['q' => $q]) ?>" class="chip"><?= esc($label) ?></a>
            <?php endforeach; ?>
        </div>

        <div class="mx-auto mt-10 flex flex-col items-center justify-center gap-3 sm:flex-row">
            <a href="<?= site_url('publicar') ?>" class="btn-dark btn-lg"><?= icon('plus') ?>Publicar gratis</a>
            <a href="<?= site_url('publicar') ?>?tipo=REQUEST" class="btn-outline btn-lg"><?= icon('magnifying-glass-location') ?>Publicar lo que busco</a>
        </div>
    </div>
</section>

<!-- ===== Categorías ===== -->
<section class="container-app mt-14" aria-labelledby="cat-title">
    <?= component('section_header', ['title' => 'Explora por categoría', 'subtitle' => 'Todo lo que necesitas, en un solo lugar.']) ?>
    <h2 id="cat-title" class="sr-only">Categorías</h2>
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-7">
        <?php foreach ($categories as $cat): if (! $cat['show_in_home']) { continue; } ?>
            <a href="<?= esc(site_url($cat['slug']), 'attr') ?>" class="card group flex flex-col items-center gap-3 p-5 text-center transition-all hover:-translate-y-1 hover:border-brand hover:shadow-pop">
                <span class="flex size-14 items-center justify-center rounded-2xl bg-brand-soft text-2xl text-brand-ink transition-colors group-hover:bg-brand group-hover:text-on-brand"><?= icon($cat['icon']) ?></span>
                <span class="text-sm font-bold"><?= esc($cat['name']) ?></span>
            </a>
        <?php endforeach; ?>
        <a href="<?= site_url('profesionales') ?>" class="card group flex flex-col items-center gap-3 p-5 text-center transition-all hover:-translate-y-1 hover:border-brand hover:shadow-pop">
            <span class="flex size-14 items-center justify-center rounded-2xl bg-brand-soft text-2xl text-brand-ink transition-colors group-hover:bg-brand group-hover:text-on-brand"><?= icon('user-tie') ?></span>
            <span class="text-sm font-bold">Profesionales</span>
        </a>
        <a href="<?= site_url('empresas') ?>" class="card group flex flex-col items-center gap-3 p-5 text-center transition-all hover:-translate-y-1 hover:border-brand hover:shadow-pop">
            <span class="flex size-14 items-center justify-center rounded-2xl bg-brand-soft text-2xl text-brand-ink transition-colors group-hover:bg-brand group-hover:text-on-brand"><?= icon('building') ?></span>
            <span class="text-sm font-bold">Empresas</span>
        </a>
    </div>
</section>

<?php if (! empty($ad)): ?>
    <section class="container-app mt-10"><?= component('ad_banner', ['ad' => $ad]) ?></section>
<?php endif; ?>

<!-- ===== Solicitudes recientes (necesidad ↔ oferta) ===== -->
<section class="container-app mt-16" aria-labelledby="req-title">
    <div class="overflow-hidden rounded-[2rem] border border-line bg-surface">
        <div class="grid gap-0 lg:grid-cols-5">
            <div class="bg-fg p-8 text-page sm:p-10 lg:col-span-2">
                <span class="badge-solid mb-4"><?= icon('magnifying-glass-location') ?>Estoy buscando</span>
                <h2 id="req-title" class="text-3xl font-extrabold tracking-tight !text-page">Tú dices qué necesitas. Los que saben, te cotizan.</h2>
                <p class="mt-4 text-sm opacity-80">Publica una solicitud en 2 minutos —un fotógrafo, un maestro, una casa para arrendar— y recibe propuestas de profesionales y empresas. Compara y elige.</p>
                <div class="mt-7 flex flex-wrap gap-3">
                    <a href="<?= site_url('publicar') ?>?tipo=REQUEST" class="btn-primary">Publicar solicitud</a>
                    <a href="<?= site_url('solicitudes') ?>" class="btn bg-white/10 text-page hover:bg-white/20">Ver solicitudes</a>
                </div>
                <p class="mt-6 text-xs opacity-70"><?= icon('briefcase') ?> ¿Eres profesional? Encuentra clientes respondiendo solicitudes.</p>
            </div>
            <div class="p-5 sm:p-8 lg:col-span-3">
                <h3 class="mb-4 text-sm font-bold uppercase tracking-wide text-muted">Solicitudes recientes</h3>
                <?php if ($requests === []): ?>
                    <?= component('empty_state', ['title' => 'Aún no hay solicitudes', 'text' => 'Sé la primera persona en publicar lo que necesita.', 'icon' => 'magnifying-glass-location', 'actionLabel' => 'Publicar solicitud', 'actionHref' => site_url('publicar') . '?tipo=REQUEST']) ?>
                <?php else: ?>
                    <div class="grid gap-4 sm:grid-cols-2"><?php foreach ($requests as $l): ?><?= component('request_card', ['listing' => $l]) ?><?php endforeach; ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- ===== Destacadas ===== -->
<?php if ($featured !== []): ?>
<section class="container-app mt-16" aria-labelledby="feat-title">
    <?= component('section_header', ['title' => 'Publicaciones destacadas', 'subtitle' => 'Lo mejor de YoBusco, seleccionado para ti.', 'href' => site_url('buscar') . '?destacados=1', 'linkLabel' => 'Ver destacadas']) ?>
    <h2 id="feat-title" class="sr-only">Destacadas</h2>
    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4"><?php foreach ($featured as $l): ?><?= component('listing_card', ['listing' => $l]) ?><?php endforeach; ?></div>
</section>
<?php endif; ?>

<!-- ===== Propiedades ===== -->
<section class="container-app mt-16" aria-labelledby="prop-title">
    <?= component('section_header', ['title' => 'Encuentra tu próximo hogar', 'subtitle' => 'Casas, departamentos, parcelas y más en todo Chile.', 'href' => site_url('propiedades'), 'linkLabel' => 'Ver propiedades']) ?>
    <h2 id="prop-title" class="sr-only">Propiedades</h2>
    <div x-data="tabs('venta')">
        <div class="mb-5 inline-flex rounded-2xl border border-line bg-surface p-1" role="tablist">
            <button type="button" role="tab" @click="select('venta')" :aria-selected="tab === 'venta'" class="rounded-xl px-5 py-2 text-sm font-bold transition-colors" :class="tab === 'venta' ? 'bg-brand text-on-brand' : 'text-muted hover:text-fg'">En venta</button>
            <button type="button" role="tab" @click="select('arriendo')" :aria-selected="tab === 'arriendo'" class="rounded-xl px-5 py-2 text-sm font-bold transition-colors" :class="tab === 'arriendo' ? 'bg-brand text-on-brand' : 'text-muted hover:text-fg'">En arriendo</button>
        </div>
        <div x-show="tab === 'venta'">
            <?php if ($forSale === []): ?><?= component('empty_state', ['title' => 'Aún no hay propiedades en venta', 'icon' => 'house', 'actionLabel' => 'Publicar propiedad', 'actionHref' => site_url('publicar')]) ?>
            <?php else: ?><div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4"><?php foreach ($forSale as $l): ?><?= component('property_card', ['listing' => $l]) ?><?php endforeach; ?></div>
            <p class="mt-5 text-center sm:hidden"><a class="font-bold text-brand-ink" href="<?= site_url('propiedades/venta') ?>">Ver todas en venta</a></p><?php endif; ?>
        </div>
        <div x-show="tab === 'arriendo'" x-cloak>
            <?php if ($forRent === []): ?><?= component('empty_state', ['title' => 'Aún no hay propiedades en arriendo', 'icon' => 'key', 'actionLabel' => 'Publicar propiedad', 'actionHref' => site_url('publicar')]) ?>
            <?php else: ?><div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4"><?php foreach ($forRent as $l): ?><?= component('property_card', ['listing' => $l]) ?><?php endforeach; ?></div>
            <p class="mt-5 text-center sm:hidden"><a class="font-bold text-brand-ink" href="<?= site_url('propiedades/arriendo') ?>">Ver todas en arriendo</a></p><?php endif; ?>
        </div>
    </div>
    <div class="mt-6 flex flex-wrap items-center gap-2">
        <span class="text-sm text-muted">Ciudades:</span>
        <?php foreach ($majors as $m): ?><a class="chip" href="<?= site_url('propiedades') . '?' . http_build_query(['comuna' => $m['id']]) ?>"><?= esc($m['name']) ?></a><?php endforeach; ?>
    </div>
</section>

<!-- ===== Recientes ===== -->
<?php if ($latest !== []): ?>
<section class="container-app mt-16">
    <?= component('section_header', ['title' => 'Recién publicado', 'subtitle' => 'Productos y servicios nuevos cerca de ti.', 'href' => site_url('buscar') . '?orden=recent', 'linkLabel' => 'Ver más']) ?>
    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4"><?php foreach ($latest as $l): ?><?= component('listing_card', ['listing' => $l]) ?><?php endforeach; ?></div>
</section>
<?php endif; ?>

<!-- ===== Profesionales y empresas ===== -->
<?php if ($pros !== []): ?>
<section class="container-app mt-16">
    <?= component('section_header', ['title' => 'Profesionales destacados', 'subtitle' => 'Perfiles con reputación real, construida por operaciones reales.', 'href' => site_url('profesionales')]) ?>
    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3"><?php foreach ($pros as $p): ?><?= component('professional_card', ['pro' => $p]) ?><?php endforeach; ?></div>
</section>
<?php endif; ?>

<?php if ($businesses !== []): ?>
<section class="container-app mt-16">
    <?= component('section_header', ['title' => 'Empresas', 'subtitle' => 'Negocios e inmobiliarias de confianza.', 'href' => site_url('empresas')]) ?>
    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3"><?php foreach ($businesses as $b): ?><?= component('business_card', ['biz' => $b]) ?><?php endforeach; ?></div>
</section>
<?php endif; ?>

<!-- ===== Cómo funciona ===== -->
<section class="container-app mt-20" aria-labelledby="how-title">
    <div class="text-center">
        <h2 id="how-title" class="section-title">Cómo funciona YoBusco</h2>
        <p class="mx-auto mt-2 max-w-2xl text-muted">Necesidad ↔ oferta. Funciona en los dos sentidos.</p>
    </div>
    <div class="mt-10 grid gap-6 lg:grid-cols-2">
        <div class="card p-7">
            <h3 class="mb-5 flex items-center gap-2 text-lg font-extrabold"><span class="flex size-9 items-center justify-center rounded-xl bg-brand text-on-brand"><?= icon('magnifying-glass') ?></span>Si necesitas algo</h3>
            <ol class="space-y-5">
                <?php foreach ([['Busca', 'Escribe lo que necesitas con tus palabras. Interpretamos categoría, comuna y presupuesto.'], ['No lo encuentras: publícalo', 'Crea una solicitud y los que ofrecen lo que buscas la reciben.'], ['Compara y elige', 'Recibe cotizaciones, mira reputación, chatea y acepta la mejor propuesta.']] as $i => [$t, $d]): ?>
                    <li class="flex gap-4"><span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-surface-2 text-sm font-extrabold"><?= $i + 1 ?></span><div><p class="font-bold"><?= esc($t) ?></p><p class="text-sm text-muted"><?= esc($d) ?></p></div></li>
                <?php endforeach; ?>
            </ol>
        </div>
        <div class="card p-7">
            <h3 class="mb-5 flex items-center gap-2 text-lg font-extrabold"><span class="flex size-9 items-center justify-center rounded-xl bg-fg text-page"><?= icon('store') ?></span>Si tienes algo que ofrecer</h3>
            <ol class="space-y-5">
                <?php foreach ([['Publica gratis', 'Producto, servicio, propiedad o negocio. Tu asistente de publicación te guía paso a paso.'], ['Te encuentran', 'Te mostramos a quienes buscan justo lo que ofreces y te avisamos de solicitudes que coinciden.'], ['Cotiza, concreta y crece', 'Responde con tu propuesta, cierra la operación y gana reputación verificable.']] as $i => [$t, $d]): ?>
                    <li class="flex gap-4"><span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-surface-2 text-sm font-extrabold"><?= $i + 1 ?></span><div><p class="font-bold"><?= esc($t) ?></p><p class="text-sm text-muted"><?= esc($d) ?></p></div></li>
                <?php endforeach; ?>
            </ol>
        </div>
    </div>
</section>

<!-- ===== Confianza ===== -->
<section class="container-app mt-14">
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <?php foreach ([['shield-halved', 'Moderación activa', 'Revisamos textos e imágenes y te protegemos de estafas.'], ['user-lock', 'Tus datos, protegidos', 'Tu RUT, teléfono y dirección no se muestran públicamente.'], ['star', 'Reputación real', 'Solo se califica tras una operación concretada.'], ['comments', 'Chat seguro', 'Conversa dentro de YoBusco, sin exponer tus datos.']] as [$ic, $t, $d]): ?>
            <div class="card-flat flex gap-4 p-5"><span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-lg text-brand-ink"><?= icon($ic) ?></span><div><p class="font-bold"><?= esc($t) ?></p><p class="mt-0.5 text-sm text-muted"><?= esc($d) ?></p></div></div>
        <?php endforeach; ?>
    </div>
</section>

<!-- ===== Planes ===== -->
<section class="container-app mt-20" aria-labelledby="plans-title">
    <div class="text-center">
        <h2 id="plans-title" class="section-title">Empieza gratis. Crece cuando quieras.</h2>
        <p class="mx-auto mt-2 max-w-2xl text-muted">El plan Gratis permite que exista actividad. Los planes pagos venden visibilidad, herramientas, confianza y capacidad.</p>
    </div>
    <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-4 lg:items-stretch">
        <?php foreach ($plans as $row): if ($row['plan']->code === 'business_plus') { continue; } ?>
            <?= component('pricing_card', ['plan' => $row['plan'], 'features' => $row['features'], 'current' => null]) ?>
        <?php endforeach; ?>
    </div>
    <p class="mt-6 text-center"><a href="<?= site_url('planes') ?>" class="font-bold text-brand-ink hover:underline">Comparar todos los planes <?= icon('arrow-right') ?></a></p>
</section>

<!-- ===== CTA final ===== -->
<section class="container-app mt-20">
    <div class="overflow-hidden rounded-[2rem] bg-brand px-6 py-14 text-center text-on-brand sm:px-12">
        <h2 class="mx-auto max-w-2xl text-balance text-3xl font-extrabold tracking-tight !text-on-brand sm:text-4xl">Busca. Publica. Encuentra.</h2>
        <p class="mx-auto mt-3 max-w-xl text-balance font-medium opacity-90">Únete a YoBusco y conecta lo que necesitas con quien lo tiene.</p>
        <div class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
            <a href="<?= site_url(is_logged_in() ? 'publicar' : 'registro') ?>" class="btn bg-on-brand px-6 py-3.5 text-base text-brand hover:opacity-90">Crear cuenta gratis</a>
            <a href="<?= site_url('buscar') ?>" class="btn border border-on-brand/30 px-6 py-3.5 text-base text-on-brand hover:bg-on-brand/10">Explorar publicaciones</a>
        </div>
    </div>
</section>
<?= $this->endSection() ?>
