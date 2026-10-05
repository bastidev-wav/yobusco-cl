<?php
/**
 * Tarjeta de publicación: elige la variante según el tipo (producto, servicio, propiedad, solicitud).
 * @var \App\Entities\Listing $listing @var string|null $variant 'grid'|'row'
 */
switch ($listing->type) {
    case 'PROPERTY_SALE':
    case 'PROPERTY_RENT':
        echo component('property_card', ['listing' => $listing, 'variant' => $variant ?? 'grid']);
        break;
    case 'SERVICE':
        echo component('service_card', ['listing' => $listing]);
        break;
    case 'REQUEST':
        echo component('request_card', ['listing' => $listing]);
        break;
    default:
        $isFav    = listing_is_favorite($listing->id);
        $location = $listing->raw('commune_name') ?: $listing->city;
        $promo    = $listing->isSponsored() ? ['Patrocinada', 'badge-neutral'] : ($listing->isFeatured() || $listing->isPromoted() ? ['Destacada', 'badge-solid'] : null);
        ?>
<article class="group card overflow-hidden transition-all hover:-translate-y-0.5 hover:shadow-pop">
    <div class="relative aspect-[4/3] overflow-hidden bg-surface-2">
        <a href="<?= esc($listing->url(), 'attr') ?>" tabindex="-1" aria-hidden="true">
            <img src="<?= esc(media_url($listing->raw('cover_uuid'), 'medium'), 'attr') ?>" alt="" loading="lazy" decoding="async" class="size-full object-cover transition-transform duration-500 group-hover:scale-105">
        </a>
        <div class="absolute left-3 top-3 flex gap-1.5">
            <?php if ($promo): ?><span class="<?= $promo[1] ?> shadow-sm"><?= esc($promo[0]) ?></span><?php endif; ?>
            <?php if ($listing->type === 'JOB'): ?><span class="badge-info shadow-sm">Empleo</span><?php endif; ?>
        </div>
        <div class="absolute right-3 top-3"><?= component('favorite_button', ['id' => $listing->id, 'active' => $isFav, 'overlay' => true]) ?></div>
    </div>
    <div class="p-4">
        <p class="text-lg font-extrabold tracking-tight"><?= esc(price_label($listing)) ?></p>
        <h3 class="mt-1 line-clamp-2 text-sm font-semibold leading-snug"><a href="<?= esc($listing->url(), 'attr') ?>" class="after:absolute after:inset-0 hover:text-brand-ink"><span class="sr-only">Ver publicación: </span><?= esc((string) $listing->title) ?></a></h3>
        <div class="mt-3 flex items-center justify-between gap-2 text-xs text-muted">
            <span class="inline-flex min-w-0 items-center gap-1.5"><?= icon('location-dot') ?><span class="truncate"><?= esc((string) $location) ?></span></span>
            <?php if ($listing->raw('item_condition')): ?><span class="badge-neutral"><?= esc(\App\Services\ListingDetailService::CONDITIONS[$listing->raw('item_condition')] ?? '') ?></span><?php endif; ?>
        </div>
    </div>
</article>
<?php
}
