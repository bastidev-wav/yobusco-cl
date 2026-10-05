<?php
/**
 * Tarjeta de empresa (directorio). @var array<string,mixed> $biz fila de ProfileService::listBusinesses
 */
?>
<article class="card group relative p-5 transition-all hover:-translate-y-0.5 hover:shadow-pop">
    <div class="flex items-start gap-4">
        <?php if (! empty($biz['logo_uuid'])): ?>
            <img src="<?= esc(media_url($biz['logo_uuid'], 'thumb', 'avatar'), 'attr') ?>" alt="" loading="lazy" class="size-14 shrink-0 rounded-xl border border-line bg-surface-2 object-cover">
        <?php else: ?>
            <span class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-xl text-brand-ink"><?= icon($biz['is_real_estate'] ? 'house-chimney' : 'building') ?></span>
        <?php endif; ?>
        <div class="min-w-0 flex-1">
            <h3 class="truncate text-base font-bold"><a href="<?= site_url('empresas/' . $biz['slug']) ?>" class="after:absolute after:inset-0 hover:text-brand-ink"><?= esc($biz['trade_name']) ?></a></h3>
            <div class="mt-1 flex flex-wrap gap-1.5">
                <?php if ($biz['is_real_estate']): ?><span class="badge-brand">Inmobiliaria</span><?php endif; ?>
                <?php if (! empty($biz['business_verified_at'])): ?><span class="badge-success"><?= icon('building-circle-check', 'text-[0.7em]') ?>Verificada</span><?php endif; ?>
            </div>
            <?php if (! empty($biz['description'])): ?><p class="mt-2 line-clamp-2 text-sm text-muted"><?= esc($biz['description']) ?></p><?php endif; ?>
        </div>
    </div>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3 text-xs text-muted">
        <span class="inline-flex items-center gap-1.5"><?= icon('location-dot') ?><?= esc($biz['commune_name'] ?? 'Chile') ?></span>
        <span class="inline-flex items-center gap-1.5"><?= icon('tags') ?><?= plural_es((int) ($biz['listings_count'] ?? 0), 'publicación', 'publicaciones') ?></span>
        <?php if ((float) ($biz['rating_avg'] ?? 0) > 0): ?><?= component('rating', ['value' => (float) $biz['rating_avg'], 'count' => (int) $biz['rating_count']]) ?><?php endif; ?>
    </div>
</article>
