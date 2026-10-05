<?php
/**
 * Tarjeta de solicitud ("Estoy buscando"). @var \App\Entities\Listing $listing
 */
$kinds    = ['service' => ['screwdriver-wrench', 'Servicio'], 'product' => ['box-open', 'Producto'], 'property' => ['house', 'Propiedad'], 'job' => ['briefcase', 'Empleo'], 'other' => ['shapes', 'Otro']];
[$kIcon, $kLabel] = $kinds[$listing->raw('target_kind') ?: 'other'] ?? $kinds['other'];
$urgency  = ['urgent' => ['Urgente', 'badge-danger'], 'high' => ['Pronto', 'badge-warning']][$listing->raw('urgency')] ?? null;
$location = $listing->raw('commune_name') ?: $listing->city;
?>
<article class="card group relative p-5 transition-all hover:-translate-y-0.5 hover:shadow-pop">
    <div class="flex items-start gap-4">
        <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-brand-soft text-lg text-brand-ink"><?= icon($kIcon) ?></span>
        <div class="min-w-0 flex-1">
            <div class="mb-1.5 flex flex-wrap items-center gap-1.5">
                <span class="badge-brand">Busco · <?= esc($kLabel) ?></span>
                <?php if ($urgency): ?><span class="<?= $urgency[1] ?>"><?= esc($urgency[0]) ?></span><?php endif; ?>
                <?php if ($listing->isFeatured() || $listing->isPromoted()): ?><span class="badge-solid">Destacada</span><?php endif; ?>
            </div>
            <h3 class="line-clamp-2 text-base font-bold leading-snug"><a href="<?= esc($listing->url(), 'attr') ?>" class="after:absolute after:inset-0 hover:text-brand-ink"><span class="sr-only">Ver solicitud: </span><?= esc((string) $listing->title) ?></a></h3>
            <p class="mt-2 text-sm font-semibold"><?= icon('wallet', 'mr-1 text-muted') ?><?= esc(price_label($listing)) ?></p>
            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted">
                <span class="inline-flex items-center gap-1.5"><?= icon('location-dot') ?><?= esc((string) $location) ?></span>
                <span class="inline-flex items-center gap-1.5"><?= icon('clock') ?><?= esc(time_ago($listing->raw('published_at'))) ?></span>
                <span class="inline-flex items-center gap-1.5"><?= icon('file-invoice-dollar') ?><?= plural_es((int) $listing->quotes_count, 'cotización', 'cotizaciones') ?></span>
            </div>
        </div>
    </div>
</article>
