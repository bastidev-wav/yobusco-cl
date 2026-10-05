<?php
/**
 * Resumen y lista de reseñas. @var list<array<string,mixed>> $reviews @var array{avg:float,count:int,histogram:array<int,int>,criteria:array<string,float|null>} $summary
 */
$labels = \App\Services\ReviewService::CRITERIA;
?>
<?php if ($summary['count'] === 0): ?>
    <?= component('empty_state', ['title' => 'Todavía no hay reseñas', 'text' => 'Las reseñas aparecen cuando se concreta una operación real.', 'icon' => 'star']) ?>
<?php else: ?>
    <div class="grid gap-6 md:grid-cols-[14rem_1fr]">
        <div class="card-flat p-5 text-center">
            <p class="text-5xl font-extrabold tracking-tight"><?= rating_label($summary['avg']) ?></p>
            <div class="mt-1 flex justify-center"><?= component('rating', ['value' => $summary['avg'], 'size' => 'lg']) ?></div>
            <p class="mt-1 text-xs text-muted"><?= plural_es($summary['count'], 'reseña', 'reseñas') ?></p>
        </div>
        <div class="space-y-1.5">
            <?php foreach ($summary['histogram'] as $stars => $n): $pct = $summary['count'] > 0 ? round($n / $summary['count'] * 100) : 0; ?>
                <div class="flex items-center gap-3 text-xs"><span class="w-8 shrink-0 font-semibold"><?= $stars ?> ★</span>
                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-surface-2"><div class="h-full rounded-full bg-brand" x-data :style="{ width: '<?= (int) $pct ?>%' }"></div></div>
                    <span class="w-8 shrink-0 text-right text-muted"><?= (int) $n ?></span></div>
            <?php endforeach; ?>
            <div class="flex flex-wrap gap-x-5 gap-y-1 pt-3 text-xs text-muted">
                <?php foreach ($summary['criteria'] as $key => $avg): if ($avg === null) { continue; } ?><span><?= esc($labels[$key] ?? $key) ?>: <strong class="text-fg"><?= rating_label($avg) ?></strong></span><?php endforeach; ?>
            </div>
        </div>
    </div>
    <ul class="mt-6 space-y-4">
        <?php foreach ($reviews as $r): ?>
            <li class="card-flat p-5">
                <div class="flex items-center justify-between gap-3"><div class="flex items-center gap-3"><?= component('avatar', ['name' => $r['reviewer_name'], 'size' => 'sm']) ?><div><p class="text-sm font-bold"><?= esc($r['reviewer_name']) ?></p><p class="text-xs text-muted"><?= esc(date_es($r['created_at'])) ?><?php if (! empty($r['listing_title'])): ?> · <?= esc($r['listing_title']) ?><?php endif; ?></p></div></div><?= component('rating', ['value' => (float) $r['rating']]) ?></div>
                <?php if (! empty($r['comment'])): ?><p class="mt-3 text-sm"><?= esc($r['comment']) ?></p><?php endif; ?>
                <?php if (! empty($r['reply'])): ?><div class="mt-3 rounded-xl bg-surface-2 p-3 text-sm"><p class="text-xs font-bold text-muted">Respuesta</p><p class="mt-1"><?= esc($r['reply']) ?></p></div><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
