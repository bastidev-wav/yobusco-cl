<?php /** Métrica. @var string $label @var string|int|float $value @var string|null $icon @var string|null $hint */ ?>
<div class="card p-5">
    <div class="flex items-center justify-between">
        <p class="text-sm font-semibold text-muted"><?= esc($label) ?></p>
        <?php if (! empty($icon)): ?><span class="flex size-9 items-center justify-center rounded-xl bg-brand-soft text-brand-ink"><?= icon($icon) ?></span><?php endif; ?>
    </div>
    <p class="mt-2 text-3xl font-extrabold tabular-nums tracking-tight"><?= esc((string) $value) ?></p>
    <?php if (! empty($hint)): ?><p class="mt-1 text-xs text-muted"><?= esc($hint) ?></p><?php endif; ?>
</div>
