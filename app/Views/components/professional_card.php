<?php
/**
 * Tarjeta de profesional (directorio). @var array<string,mixed> $pro fila de ProfileService::listProfessionals
 */
$badges = ['identity' => ! empty($pro['identity_verified_at']), 'phone' => ! empty($pro['phone_verified_at'])];
?>
<article class="card group relative p-5 transition-all hover:-translate-y-0.5 hover:shadow-pop">
    <div class="flex items-start gap-4">
        <?= component('avatar', ['uuid' => $pro['avatar_uuid'] ?? null, 'name' => $pro['display_name'], 'size' => 'md']) ?>
        <div class="min-w-0 flex-1">
            <h3 class="truncate text-base font-bold"><a href="<?= site_url('profesionales/' . $pro['slug']) ?>" class="after:absolute after:inset-0 hover:text-brand-ink"><?= esc($pro['display_name']) ?></a></h3>
            <?php if (! empty($pro['headline'])): ?><p class="mt-0.5 line-clamp-2 text-sm text-muted"><?= esc($pro['headline']) ?></p><?php endif; ?>
            <div class="mt-2"><?= component('verified_badges', ['badges' => $badges, 'compact' => true]) ?></div>
        </div>
    </div>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3 text-xs text-muted">
        <?php if ((float) ($pro['rating_avg'] ?? 0) > 0): ?><?= component('rating', ['value' => (float) $pro['rating_avg'], 'count' => (int) $pro['rating_count']]) ?><?php else: ?><span>Sin reseñas aún</span><?php endif; ?>
        <span class="inline-flex items-center gap-1.5"><?= icon('location-dot') ?><?= esc($pro['commune_name'] ?? 'Chile') ?></span>
        <?php if (! empty($pro['experience_years'])): ?><span class="inline-flex items-center gap-1.5"><?= icon('award') ?><?= (int) $pro['experience_years'] ?> años</span><?php endif; ?>
        <?php if (! empty($pro['services_count'])): ?><span class="inline-flex items-center gap-1.5"><?= icon('tags') ?><?= plural_es((int) $pro['services_count'], 'servicio', 'servicios') ?></span><?php endif; ?>
    </div>
</article>
