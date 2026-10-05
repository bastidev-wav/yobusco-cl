<?php
/**
 * Paso final (flujos general, propiedad y solicitud): resumen y publicación.
 * @var \App\Entities\Listing $listing @var \App\Entities\Listing|null $preview @var \App\Services\GateResult $gate
 */
$missing = service('listings')->completenessErrors($listing);
$p       = $preview ?? $listing;
$isRequest = $listing->isRequest();
?>
<div class="space-y-6">
    <div class="grid gap-6 md:grid-cols-[20rem_1fr]">
        <div class="pointer-events-none select-none" aria-hidden="true"><?= component('listing_card', ['listing' => $p]) ?></div>
        <div class="space-y-3">
            <h2 class="text-lg font-extrabold"><?= esc((string) ($listing->title ?: 'Sin título')) ?></h2>
            <p class="text-xl font-extrabold"><?= esc(price_label($p)) ?></p>
            <p class="whitespace-pre-line text-sm text-muted"><?= esc(\App\Libraries\Text::excerpt((string) $listing->description, 260)) ?></p>
            <p class="text-sm text-muted"><?= icon('location-dot', 'mr-1') ?><?= esc($p->raw('commune_name') ?: 'Sin comuna') ?><?php if (! $isRequest): ?> · <?= icon('images', 'mx-1') ?><?= plural_es(count($images ?? []), 'foto', 'fotos') ?><?php endif; ?></p>
        </div>
    </div>

    <?php if ($missing !== []): ?>
        <div class="rounded-2xl border border-warning/40 bg-warning-soft p-4 text-sm" role="alert">
            <p class="mb-2 font-bold"><?= icon('triangle-exclamation') ?> Falta completar algunos datos antes de publicar</p>
            <ul class="list-disc space-y-1 pl-5"><?php foreach ($missing as $m): ?><li><?= esc($m) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?= view('publish/_final_options', ['listing' => $listing, 'user' => $user, 'gate' => $gate, 'withContact' => ! $listing->isProperty()]) ?>
</div>
