<?php
/**
 * Estrellas. @var float|null $value @var int|null $count @var string|null $size
 */
$value = (float) ($value ?? 0);
$count = $count ?? null;
$size  = $size ?? 'sm';
$cls   = $size === 'lg' ? 'text-lg' : 'text-xs';
?>
<span class="inline-flex items-center gap-1" role="img" aria-label="Calificación <?= rating_label($value) ?> de 5<?= $count !== null ? ' basada en ' . (int) $count . ' reseñas' : '' ?>">
    <span class="inline-flex text-brand <?= $cls ?>" aria-hidden="true">
        <?php for ($i = 1; $i <= 5; $i++): ?>
            <?php if ($value >= $i - 0.25): ?><i class="fa-solid fa-star"></i>
            <?php elseif ($value >= $i - 0.75): ?><i class="fa-solid fa-star-half-stroke"></i>
            <?php else: ?><i class="fa-regular fa-star text-line-strong"></i><?php endif; ?>
        <?php endfor; ?>
    </span>
    <?php if ($value > 0): ?><span class="text-sm font-bold"><?= rating_label($value) ?></span><?php endif; ?>
    <?php if ($count !== null): ?><span class="text-xs text-muted">(<?= (int) $count ?>)</span><?php endif; ?>
</span>
