<?= $this->extend('layouts/main') ?>

<?= $this->section('head') ?>
<?php if (! empty($mapMode)): ?><link rel="stylesheet" href="<?= asset('vendor/leaflet/leaflet.css') ?>"><?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
/**
 * Vista común de resultados.
 * @var \App\Services\Search\SearchCriteria $criteria
 * @var \App\Services\Search\SearchResult $result
 */
$baseUrl     = $action;
$sortLabels  = ['relevance' => 'Más relevantes', 'recent' => 'Más recientes', 'price_asc' => 'Precio: menor a mayor', 'price_desc' => 'Precio: mayor a menor', 'rating' => 'Mejor valorados', 'distance' => 'Más cercanos', 'featured' => 'Destacados primero'];
$hiddenForSort = $queryParams;
unset($hiddenForSort['orden'], $hiddenForSort['page']);
$isRequests  = $criteria->types === ['REQUEST'];
$gridClass   = $isRequests ? 'grid gap-4 md:grid-cols-2' : 'grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3';
$q           = $criteria->query;
$publishRequestUrl = site_url('publicar') . '?' . http_build_query(array_filter(['tipo' => 'REQUEST', 'q' => $requestPrefill ?? $originalQuery, 'busqueda' => $logId]));
?>
<div class="container-app py-8">
    <?php if (! empty($breadcrumb)): ?><div class="mb-4"><?= component('breadcrumb', ['items' => $breadcrumb]) ?></div><?php endif; ?>

    <header class="mb-6">
        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl"><?= esc($title) ?></h1>
        <?php if (! empty($subtitle)): ?><p class="mt-1 max-w-3xl text-sm text-muted sm:text-base"><?= esc($subtitle) ?></p><?php endif; ?>
    </header>

    <?php if (($mode ?? '') === 'search' || ! empty($searchBar)): ?>
        <div class="mb-6"><?= component('search_bar', ['size' => 'lg', 'id' => 'results', 'value' => $originalQuery, 'action' => $action]) ?></div>
    <?php endif; ?>

    <?php if (! empty($subnav)): ?>
        <nav class="scroll-x mb-6" aria-label="Subcategorías">
            <?php foreach ($subnav as $chip): ?>
                <a href="<?= esc($chip['url'], 'attr') ?>" class="chip <?= ! empty($chip['active']) ? '!border-brand !bg-brand-soft font-bold' : '' ?>" <?= ! empty($chip['active']) ? 'aria-current="true"' : '' ?>><?php if (! empty($chip['icon'])): ?><?= icon($chip['icon'], 'text-brand-ink') ?><?php endif; ?><?= esc($chip['label']) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <?php if (! empty($intent) && $intent->hasStructure()): ?>
        <div class="mb-5 flex flex-wrap items-center gap-2 rounded-2xl border border-brand/30 bg-brand-soft p-3 text-sm">
            <span class="inline-flex items-center gap-1.5 font-bold text-brand-ink"><?= icon('wand-magic-sparkles') ?>Interpretamos tu búsqueda:</span>
            <?php foreach ($intent->matches as $m): ?><span class="badge-brand !bg-surface"><?= esc($m['label']) ?></span><?php endforeach; ?>
            <?php if ($intent->residual !== ''): ?><span class="badge-neutral !bg-surface">«<?= esc($intent->residual) ?>»</span><?php endif; ?>
            <a href="<?= esc($baseUrl . '?' . http_build_query(['q' => $originalQuery, 'sin_interpretar' => 1]), 'attr') ?>" class="ml-auto font-semibold text-brand-ink underline">Buscar solo el texto</a>
        </div>
    <?php endif; ?>

    <?php if (! empty($fallback)): ?>
        <div class="mb-5 rounded-2xl border border-info/30 bg-info-soft p-3 text-sm" role="status"><?= icon('circle-info', 'mr-1.5 text-info') ?>No encontramos coincidencias exactas con todos los filtros interpretados; te mostramos resultados relacionados con tu texto.</div>
    <?php endif; ?>

    <div class="grid gap-8 lg:grid-cols-[17rem_1fr]">
        <?= component('filter_panel', ['criteria' => $criteria, 'action' => $action, 'mode' => $mode, 'categories' => $categories, 'fixed' => $fixed]) ?>

        <section aria-label="Resultados">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-muted" role="status"><strong class="text-fg"><?= number_es($result->total) ?></strong> <?= $result->total === 1 ? 'resultado' : 'resultados' ?><?php if ($result->relaxed): ?> · coincidencias parciales<?php endif; ?></p>
                <div class="flex flex-wrap items-center gap-2">
                    <?php if (! $isRequests): ?>
                        <a href="<?= esc($baseUrl . '?' . http_build_query(array_merge($queryParams, ! empty($mapMode) ? [] : ['vista' => 'mapa'])), 'attr') ?>" class="btn-outline btn-sm"><?= icon(! empty($mapMode) ? 'table-cells-large' : 'map') ?><?= ! empty($mapMode) ? 'Ver lista' : 'Ver mapa' ?></a>
                    <?php endif; ?>
                    <div x-data="nearMe"><button type="button" class="btn-outline btn-sm" @click="locate()" :disabled="busy"><?= icon('location-crosshairs') ?>Cerca de mí</button></div>
                    <form action="<?= esc($baseUrl, 'attr') ?>" method="get" class="flex items-center gap-2" x-data>
                        <?php foreach ($hiddenForSort as $k => $v): if (is_array($v)) { foreach ($v as $kk => $vv) { if (is_array($vv)) { continue; } echo '<input type="hidden" name="' . esc($k, 'attr') . '[' . (is_int($kk) ? '' : esc((string) $kk, 'attr')) . ']" value="' . esc((string) $vv, 'attr') . '">'; } } else { echo '<input type="hidden" name="' . esc($k, 'attr') . '" value="' . esc((string) $v, 'attr') . '">'; } endforeach; ?>
                        <label for="sort" class="sr-only">Ordenar por</label>
                        <select id="sort" name="orden" class="select !w-auto !py-1.5 text-xs" @change="$el.form.submit()">
                            <?php foreach ($sortLabels as $k => $label): if ($k === 'distance' && $criteria->lat === null) { continue; } ?><option value="<?= $k ?>" <?= selected($k, $criteria->sort) ?>><?= esc($label) ?></option><?php endforeach; ?>
                        </select>
                    </form>
                </div>
            </div>

            <?php if ($result->isEmpty()): ?>
                <div class="rounded-3xl border border-dashed border-brand/50 bg-surface p-8 text-center sm:p-12">
                    <span class="mx-auto mb-4 flex size-16 items-center justify-center rounded-2xl bg-brand-soft text-2xl text-brand-ink"><?= icon('magnifying-glass-location') ?></span>
                    <h2 class="text-xl font-extrabold">No encontramos exactamente lo que buscas.</h2>
                    <p class="mx-auto mt-2 max-w-lg text-sm text-muted">Pero no te quedes sin respuesta: <strong>¿quieres publicar una solicitud?</strong> Los profesionales, vendedores y empresas que ofrecen lo que necesitas la recibirán y te enviarán propuestas.</p>
                    <div class="mt-6 flex flex-col items-center justify-center gap-3 sm:flex-row">
                        <a href="<?= esc($publishRequestUrl, 'attr') ?>" class="btn-primary btn-lg"><?= icon('paper-plane') ?>Publicar solicitud</a>
                        <a href="<?= esc($baseUrl, 'attr') ?>" class="btn-outline btn-lg">Limpiar filtros</a>
                    </div>
                    <?php if ($q !== ''): ?><p class="mt-5 text-xs text-muted">Búsqueda: «<?= esc($q) ?>». Sugerencias: revisa la ortografía, usa términos más generales o quita algún filtro.</p><?php endif; ?>
                </div>
            <?php elseif (! empty($mapMode)): ?>
                <div x-data="resultsMap({ items: <?= json_attr($mapItems) ?> })" class="overflow-hidden rounded-3xl border border-line">
                    <div x-ref="map" class="h-[32rem] w-full bg-surface-2" role="img" aria-label="Mapa con las publicaciones de los resultados"></div>
                </div>
                <?php if ($mapItems === []): ?><p class="mt-3 text-sm text-muted">Ninguna de estas publicaciones tiene ubicación en el mapa.</p><?php endif; ?>
                <div class="mt-6 <?= $gridClass ?>"><?php foreach ($result->items as $l): ?><?= component('listing_card', ['listing' => $l]) ?><?php endforeach; ?></div>
            <?php else: ?>
                <div class="<?= $gridClass ?>">
                    <?php $i = 0; foreach ($result->items as $l): $i++; ?>
                        <?= component('listing_card', ['listing' => $l]) ?>
                        <?php if ($i === 6 && ($adInline = service('ads')->forSlot('search_inline'))): ?><div class="sm:col-span-2 xl:col-span-3"><?= component('ad_banner', ['ad' => $adInline]) ?></div><?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <?= component('pagination', ['page' => $result->page, 'pages' => $result->pages(), 'baseUrl' => $baseUrl, 'params' => $queryParams]) ?>
            <?php endif; ?>

            <?php if (! $result->isEmpty() && $q !== ''): ?>
                <div class="mt-10 flex flex-col items-start justify-between gap-4 rounded-3xl bg-surface-2 p-6 sm:flex-row sm:items-center">
                    <div><p class="font-bold">¿No es exactamente lo que buscas?</p><p class="text-sm text-muted">Publica una solicitud y deja que te encuentren a ti.</p></div>
                    <a href="<?= esc($publishRequestUrl, 'attr') ?>" class="btn-dark shrink-0"><?= icon('magnifying-glass-location') ?>Publicar solicitud</a>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?php if (! empty($mapMode)): ?>
    <script src="<?= asset('vendor/leaflet/leaflet.js') ?>" defer></script>
    <script src="<?= asset('js/map.js') ?>" defer></script>
<?php endif; ?>
<?= $this->endSection() ?>
