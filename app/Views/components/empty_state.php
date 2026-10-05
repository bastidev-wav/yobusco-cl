<?php
/**
 * Estado vacío. @var string $title @var string|null $text @var string|null $icon @var string|null $actionLabel @var string|null $actionHref @var string|null $extra (HTML)
 */
?>
<div class="flex flex-col items-center rounded-3xl border border-dashed border-line-strong bg-surface px-6 py-14 text-center">
    <span class="mb-4 flex size-16 items-center justify-center rounded-2xl bg-brand-soft text-2xl text-brand-ink"><?= icon($icon ?? 'inbox') ?></span>
    <h3 class="text-lg font-bold"><?= esc($title) ?></h3>
    <?php if (! empty($text)): ?><p class="mt-2 max-w-md text-sm text-muted"><?= esc($text) ?></p><?php endif; ?>
    <?php if (! empty($actionHref)): ?><a href="<?= esc($actionHref, 'attr') ?>" class="btn-primary mt-6"><?= esc($actionLabel ?? 'Continuar') ?></a><?php endif; ?>
    <?= $extra ?? '' ?>
</div>
