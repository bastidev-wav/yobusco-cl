<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
$dates = [];
for ($i = $days - 1; $i >= 0; $i--) { $dates[] = date('Y-m-d', strtotime("-{$i} days")); }
?>
<?= component('page_header', ['title' => 'Estadísticas', 'subtitle' => (string) $listing->title, 'breadcrumb' => [['label' => 'Mis publicaciones', 'url' => site_url('cuenta/publicaciones')], ['label' => 'Estadísticas']],
    'actions' => '<a href="' . esc($listing->url(), 'attr') . '" class="btn-outline">' . icon('eye') . 'Ver publicación</a>']) ?>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?= component('stat_card', ['label' => 'Visitas', 'value' => number_es($listing->views_count), 'icon' => 'eye', 'hint' => 'Veces que se abrió tu aviso']) ?>
    <?= component('stat_card', ['label' => 'Impresiones', 'value' => number_es($listing->impressions_count), 'icon' => 'rectangle-list', 'hint' => 'Veces que apareció en resultados']) ?>
    <?= component('stat_card', ['label' => 'Contactos', 'value' => number_es($listing->contacts_count), 'icon' => 'comments', 'hint' => $listing->views_count > 0 ? number_format($listing->contacts_count / max($listing->views_count, 1) * 100, 1, ',', '.') . '% de conversión' : 'Aún sin visitas']) ?>
    <?= component('stat_card', ['label' => 'Favoritos', 'value' => number_es($listing->favorites_count), 'icon' => 'heart', 'hint' => 'Personas que la guardaron']) ?>
</div>

<?php if ($level < 1): ?>
    <div class="card mt-6 p-8 text-center">
        <span class="mx-auto mb-3 flex size-14 items-center justify-center rounded-2xl bg-brand-soft text-2xl text-brand-ink"><?= icon('chart-line') ?></span>
        <h2 class="text-lg font-extrabold">Desbloquea las estadísticas detalladas</h2>
        <p class="mx-auto mt-2 max-w-md text-sm text-muted">Con el plan Plus o superior ves la evolución diaria de visitas, contactos y favoritos para saber qué funciona.</p>
        <a href="<?= site_url('planes') ?>" class="btn-primary mt-5">Ver planes</a>
    </div>
<?php else: ?>
    <?php foreach ($series as $label => $data):
        $values = array_map(static fn (string $d): int => (int) ($data[$d] ?? 0), $dates); $max = max(max($values), 1); ?>
        <section class="card mt-6 p-6">
            <div class="mb-4 flex items-end justify-between"><h2 class="text-base font-bold"><?= esc($label) ?> · últimos <?= $days ?> días</h2><p class="text-sm text-muted">Total: <strong class="text-fg"><?= array_sum($values) ?></strong></p></div>
            <div class="flex h-32 items-end gap-1" role="img" aria-label="Gráfico de <?= esc(mb_strtolower($label), 'attr') ?> por día">
                <?php foreach ($dates as $i => $d): $v = $values[$i]; ?>
                    <div class="group relative flex-1" title="<?= esc(date_es($d)) ?>: <?= $v ?>"><div class="w-full rounded-t bg-brand/80 transition-colors group-hover:bg-brand" x-data :style="{ height: '<?= max((int) round($v / $max * 100), $v > 0 ? 6 : 2) ?>%' }"></div></div>
                <?php endforeach; ?>
            </div>
            <div class="mt-2 flex justify-between text-[11px] text-muted"><span><?= esc(date_es($dates[0])) ?></span><span><?= esc(date_es(end($dates))) ?></span></div>
        </section>
    <?php endforeach; ?>
    <?php if ($level < 2): ?><p class="mt-4 text-center text-sm text-muted">Con el plan PRO o superior accedes a estadísticas avanzadas (ciudades, categorías y más). <a class="font-semibold text-brand-ink underline" href="<?= site_url('planes') ?>">Ver planes</a></p><?php endif; ?>
<?php endif; ?>

<?php if ($promotions !== []): ?>
    <section class="card mt-6 p-6"><h2 class="mb-3 text-base font-bold">Promociones</h2>
        <ul class="divide-y divide-line text-sm"><?php foreach ($promotions as $p): ?><li class="flex items-center justify-between gap-3 py-2.5"><span><strong><?= esc(\App\Services\PromotionService::KINDS[$p['kind']]['label'] ?? $p['kind']) ?></strong> · <?= esc(date_es($p['starts_at'])) ?> a <?= esc(date_es($p['ends_at'])) ?></span><span class="text-muted"><?= (int) $p['credits_spent'] ?> créditos</span></li><?php endforeach; ?></ul></section>
<?php endif; ?>
<?= $this->endSection() ?>
