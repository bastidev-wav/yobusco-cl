<?php
/**
 * Tarjeta de servicio. @var \App\Entities\Listing $listing
 */
$isFav    = listing_is_favorite($listing->id);
$location = $listing->raw('commune_name') ?: $listing->city;
$promo    = $listing->isSponsored() ? ['Patrocinada', 'badge-neutral'] : ($listing->isFeatured() || $listing->isPromoted() ? ['Destacada', 'badge-solid'] : null);
$modality = ['onsite' => 'Presencial', 'remote' => 'Remoto', 'both' => 'Presencial y remoto'][$listing->raw('modality')] ?? null;
$seller   = seller_name($listing);
$badges   = ['identity' => (bool) $listing->raw('seller_identity_verified'), 'business' => (bool) $listing->raw('seller_business_verified')];
?>
<article class="group card relative overflow-hidden transition-all hover:-translate-y-0.5 hover:shadow-pop">
    <div class="relative aspect-[16/10] overflow-hidden bg-surface-2">
        <img src="<?= esc(media_url($listing->raw('cover_uuid'), 'medium', 'service'), 'attr') ?>" alt="" loading="lazy" decoding="async" class="size-full object-cover transition-transform duration-500 group-hover:scale-105">
        <div class="absolute left-3 top-3 flex gap-1.5">
            <span class="badge-brand shadow-sm"><?= icon('screwdriver-wrench', 'text-[0.7em]') ?>Servicio</span>
            <?php if ($promo): ?><span class="<?= $promo[1] ?> shadow-sm"><?= esc($promo[0]) ?></span><?php endif; ?>
        </div>
        <div class="absolute right-3 top-3"><?= component('favorite_button', ['id' => $listing->id, 'active' => $isFav, 'overlay' => true]) ?></div>
    </div>
    <div class="p-4">
        <div class="flex items-center gap-2">
            <?= component('avatar', ['name' => $seller, 'size' => 'xs']) ?>
            <span class="truncate text-xs font-semibold"><?= esc($seller) ?></span>
            <?= component('verified_badges', ['badges' => $badges, 'compact' => true]) ?>
            <?php if ((float) $listing->raw('seller_rating') > 0): ?><span class="ml-auto"><?= component('rating', ['value' => (float) $listing->raw('seller_rating'), 'count' => (int) $listing->raw('seller_rating_count')]) ?></span><?php endif; ?>
        </div>
        <h3 class="mt-3 line-clamp-2 text-sm font-bold leading-snug"><a href="<?= esc($listing->url(), 'attr') ?>" class="after:absolute after:inset-0 hover:text-brand-ink"><span class="sr-only">Ver servicio: </span><?= esc((string) $listing->title) ?></a></h3>
        <p class="mt-2 text-base font-extrabold"><?= esc(price_label($listing)) ?><?php if ($listing->raw('price_unit')): ?><span class="text-xs font-medium text-muted"> / <?= esc($listing->raw('price_unit')) ?></span><?php endif; ?></p>
        <p class="mt-2 flex items-center justify-between gap-2 text-xs text-muted">
            <span class="inline-flex min-w-0 items-center gap-1.5"><?= icon('location-dot') ?><span class="truncate"><?= esc((string) $location) ?></span></span>
            <?php if ($modality): ?><span class="shrink-0"><?= esc($modality) ?></span><?php endif; ?>
        </p>
    </div>
</article>
