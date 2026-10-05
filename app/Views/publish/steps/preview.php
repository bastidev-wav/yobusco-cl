<?php
/**
 * Paso: vista previa. Muestra cómo se verá la tarjeta y la lista de lo que falta.
 * @var \App\Entities\Listing $listing @var \App\Entities\Listing|null $preview @var list<string> $errors_list @var list<array> $images @var \App\Services\GateResult $gate @var array $steps
 */
$missing = service('listings')->completenessErrors($listing);
$p      = $preview ?? $listing;
$final  = $step['final'];
?>
<div class="space-y-6">
    <p class="text-sm text-muted">Así se verá tu publicación en los resultados. Revisa que todo esté correcto: puedes volver a cualquier paso para corregir.</p>

    <div class="grid gap-6 md:grid-cols-[20rem_1fr]">
        <div class="pointer-events-none select-none" aria-hidden="true"><?= component('listing_card', ['listing' => $p]) ?></div>
        <div class="space-y-4">
            <h2 class="text-lg font-extrabold"><?= esc((string) ($listing->title ?: 'Sin título')) ?></h2>
            <p class="text-xl font-extrabold"><?= esc(price_label($p)) ?></p>
            <p class="whitespace-pre-line text-sm text-muted"><?= esc(\App\Libraries\Text::excerpt((string) $listing->description, 280)) ?></p>
            <p class="text-sm text-muted"><?= icon('images', 'mr-1') ?><?= plural_es(count($images), 'foto', 'fotos') ?> · <?= icon('location-dot', 'mx-1') ?><?= esc($p->raw('commune_name') ?: 'Sin comuna') ?></p>
        </div>
    </div>

    <?php if ($missing !== []): ?>
        <div class="rounded-2xl border border-warning/40 bg-warning-soft p-4 text-sm" role="alert">
            <p class="mb-2 font-bold"><?= icon('triangle-exclamation') ?> Falta completar algunos datos antes de publicar</p>
            <ul class="list-disc space-y-1 pl-5"><?php foreach ($missing as $m): ?><li><?= esc($m) ?></li><?php endforeach; ?></ul>
        </div>
    <?php else: ?>
        <div class="rounded-2xl border border-success/30 bg-success-soft p-4 text-sm text-success" role="status"><?= icon('circle-check') ?> ¡Todo listo! Tu publicación está completa.</div>
    <?php endif; ?>

    <?php if ($final): ?>
        <?= view('publish/_final_options', ['listing' => $listing, 'user' => $user, 'gate' => $gate, 'withContact' => true]) ?>
    <?php endif; ?>
</div>
