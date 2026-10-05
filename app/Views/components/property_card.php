<?php
/**
 * Tarjeta de propiedad. @var \App\Entities\Listing $listing @var string|null $variant grid|row
 */
$isRent   = $listing->type === 'PROPERTY_RENT';
$isFav    = listing_is_favorite($listing->id);
$location = trim((string) $listing->raw('commune_name') . ($listing->raw('region_name') && $listing->raw('commune_name') !== $listing->raw('region_name') ? ', ' . $listing->city : ''));
$promo    = $listing->isSponsored() ? ['Patrocinada', 'badge-neutral'] : ($listing->isFeatured() || $listing->isPromoted() ? ['Destacada', 'badge-solid'] : null);
$clp      = ($listing->currency !== 'CLP' && $listing->price_clp) ? money($listing->price_clp) : '';
$area     = $listing->raw('built_area') ?: $listing->raw('land_area');
?>
<article class="group card overflow-hidden transition-all hover:-translate-y-0.5 hover:shadow-pop <?= ($variant ?? 'grid') === 'row' ? 'sm:flex' : '' ?>">
    <div class="relative aspect-[4/3] overflow-hidden bg-surface-2 <?= ($variant ?? 'grid') === 'row' ? 'sm:aspect-auto sm:w-72 sm:shrink-0' : '' ?>">
        <img src="<?= esc(media_url($listing->raw('cover_uuid'), 'medium', 'property'), 'attr') ?>" alt="" loading="lazy" decoding="async" class="size-full object-cover transition-transform duration-500 group-hover:scale-105">
        <div class="absolute left-3 top-3 flex gap-1.5">
            <span class="<?= $isRent ? 'badge-info' : 'badge-success' ?> shadow-sm"><?= $isRent ? 'Arriendo' : 'Venta' ?></span>
            <?php if ($promo): ?><span class="<?= $promo[1] ?> shadow-sm"><?= esc($promo[0]) ?></span><?php endif; ?>
        </div>
        <div class="absolute right-3 top-3"><?= component('favorite_button', ['id' => $listing->id, 'active' => $isFav, 'overlay' => true]) ?></div>
    </div>
    <div class="relative flex-1 p-4">
        <p class="text-xl font-extrabold tracking-tight"><?= esc(price_label($listing)) ?></p>
        <?php if ($clp): ?><p class="text-xs text-muted">≈ <?= esc($clp) ?><?= $isRent ? '/mes' : '' ?></p><?php endif; ?>
        <h3 class="mt-1.5 line-clamp-2 text-sm font-semibold leading-snug"><a href="<?= esc($listing->url(), 'attr') ?>" class="after:absolute after:inset-0 hover:text-brand-ink"><span class="sr-only">Ver propiedad: </span><?= esc((string) $listing->title) ?></a></h3>
        <p class="mt-1 flex items-center gap-1.5 text-xs text-muted"><?= icon('location-dot') ?><span class="truncate"><?= esc($location) ?></span></p>
        <ul class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line pt-3 text-xs font-semibold">
            <?php if ($listing->raw('bedrooms')): ?><li class="inline-flex items-center gap-1.5" title="Dormitorios"><?= icon('bed', 'text-muted') ?><?= (int) $listing->raw('bedrooms') ?> <span class="sr-only">dormitorios</span></li><?php endif; ?>
            <?php if ($listing->raw('bathrooms')): ?><li class="inline-flex items-center gap-1.5" title="Baños"><?= icon('bath', 'text-muted') ?><?= (int) $listing->raw('bathrooms') ?> <span class="sr-only">baños</span></li><?php endif; ?>
            <?php if ($area): ?><li class="inline-flex items-center gap-1.5" title="Superficie"><?= icon('ruler-combined', 'text-muted') ?><?= esc(area_label($area)) ?></li><?php endif; ?>
            <?php if ($listing->raw('parking_spots')): ?><li class="inline-flex items-center gap-1.5" title="Estacionamientos"><?= icon('car', 'text-muted') ?><?= (int) $listing->raw('parking_spots') ?> <span class="sr-only">estacionamientos</span></li><?php endif; ?>
        </ul>
    </div>
</article>
