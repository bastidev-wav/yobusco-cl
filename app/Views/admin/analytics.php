<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
$items = []; foreach (['7' => '7 días', '30' => '30 días', '90' => '90 días'] as $k => $l) { $items[] = ['label' => $l, 'url' => site_url('admin/analitica') . '?rango=' . $k, 'active' => $range === (string) $k]; }
$maxFunnel = max(array_map(static fn (array $f): int => $f[1], $funnel)) ?: 1;
$rank = static function (array $rows, string $label, string $key = 'name') {
    ob_start(); ?>
    <?php if ($rows === []): ?><p class="text-sm text-muted">Sin datos en el período.</p><?php else: $max = max(array_map(static fn ($r) => (int) $r['total'], $rows)) ?: 1; ?>
        <ol class="space-y-2.5 text-sm"><?php foreach ($rows as $r): ?><li><div class="flex justify-between gap-3"><span class="truncate font-semibold"><?= esc((string) $r[$key]) ?></span><span class="tabular-nums text-muted"><?= number_es($r['total']) ?></span></div><div class="mt-1 h-1.5 overflow-hidden rounded-full bg-surface-2"><div class="h-full rounded-full bg-brand" x-data :style="{ width: '<?= (int) round($r['total'] / $max * 100) ?>%' }"></div></div></li><?php endforeach; ?></ol>
    <?php endif; ?>
    <?php return (string) ob_get_clean();
};
?>
<?= component('page_header', ['title' => 'Analítica', 'subtitle' => 'Datos agregados y anónimos de uso y negocio.']) ?>
<div class="mb-5"><?= component('tabs', ['items' => $items]) ?></div>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?= component('stat_card', ['label' => 'Ingresos', 'value' => money($revenue), 'icon' => 'sack-dollar', 'hint' => 'Pagos confirmados']) ?>
    <?= component('stat_card', ['label' => 'Visita → contacto', 'value' => number_es($conversions['view_to_contact'], 1) . '%', 'icon' => 'comments', 'hint' => 'Contactos / visitas']) ?>
    <?= component('stat_card', ['label' => 'Cotización aceptada', 'value' => number_es($conversions['quote_accept'], 1) . '%', 'icon' => 'handshake', 'hint' => 'Aceptadas / enviadas']) ?>
    <?= component('stat_card', ['label' => 'Búsquedas sin resultados', 'value' => number_es($searchStats['noneRate'], 1) . '%', 'icon' => 'magnifying-glass-minus', 'hint' => number_es($searchStats['none']) . ' de ' . number_es($searchStats['total']) . ' · ' . number_es($searchStats['converted']) . ' pasaron a solicitud (' . number_es($searchStats['convRate'], 1) . '%)']) ?>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-2 xl:grid-cols-3">
    <section class="card p-5"><?= component('bar_chart', ['series' => $searchSeries, 'title' => 'Búsquedas']) ?></section>
    <section class="card p-5"><?= component('bar_chart', ['series' => $viewSeries, 'title' => 'Visitas a publicaciones']) ?></section>
    <section class="card p-5"><?= component('bar_chart', ['series' => $contactSeries, 'title' => 'Contactos']) ?></section>
    <section class="card p-5"><?= component('bar_chart', ['series' => $registerSeries, 'title' => 'Registros']) ?></section>
    <section class="card p-5 lg:col-span-2"><?= component('bar_chart', ['series' => $revenueSeries, 'title' => 'Ingresos por día', 'money' => true]) ?></section>
</div>

<section class="card mt-6 p-6" aria-labelledby="embudo">
    <h2 id="embudo" class="mb-4 text-base font-bold">Embudo de actividad</h2>
    <ol class="space-y-3"><?php foreach ($funnel as $i => [$label, $n]): ?>
        <li><div class="flex justify-between text-sm"><span class="font-semibold"><?= $label ?></span><span class="tabular-nums"><?= number_es($n) ?></span></div>
            <div class="mt-1 h-3 overflow-hidden rounded-full bg-surface-2"><div class="h-full rounded-full bg-brand" x-data :style="{ width: '<?= max((int) round($n / $maxFunnel * 100), $n > 0 ? 2 : 0) ?>%', opacity: '<?= 1 - $i * 0.12 ?>' }"></div></div></li>
    <?php endforeach; ?></ol>
</section>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="card p-6" aria-labelledby="zero"><div class="mb-4 flex items-center justify-between"><h2 id="zero" class="text-base font-bold">Lo que la gente busca y no encuentra</h2><span class="badge-brand">Oportunidades</span></div>
        <?= $rank($zero, 'Búsquedas', 'query') ?><p class="mt-4 text-xs text-muted">Cada búsqueda sin resultados es una necesidad: se le ofrece publicar una solicitud para que lleguen cotizaciones.</p></section>
    <section class="card p-6" aria-labelledby="top"><h2 id="top" class="mb-4 text-base font-bold">Búsquedas más frecuentes</h2><?= $rank($topSearches, 'Búsquedas', 'query') ?></section>
    <section class="card p-6" aria-labelledby="cats"><h2 id="cats" class="mb-4 text-base font-bold">Categorías con más interés</h2><?= $rank($categories, 'Categorías') ?></section>
    <section class="card p-6" aria-labelledby="cities"><h2 id="cities" class="mb-4 text-base font-bold">Comunas con más actividad</h2><?= $rank($cities, 'Comunas') ?></section>
</div>
<?= $this->endSection() ?>
