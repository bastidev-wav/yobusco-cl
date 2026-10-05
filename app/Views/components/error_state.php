<?php /** Estado de error. @var string|null $title @var string|null $text @var string|null $actionHref @var string|null $actionLabel */ ?>
<div class="flex flex-col items-center rounded-3xl border border-danger/30 bg-danger-soft px-6 py-12 text-center" role="alert">
    <span class="mb-3 text-3xl text-danger"><?= icon('triangle-exclamation') ?></span>
    <h2 class="text-lg font-bold"><?= esc($title ?? 'Algo salió mal') ?></h2>
    <?php if (! empty($text)): ?><p class="mt-2 max-w-md text-sm text-muted"><?= esc($text) ?></p><?php endif; ?>
    <?php if (! empty($actionHref)): ?><a href="<?= esc($actionHref, 'attr') ?>" class="btn-outline mt-5"><?= esc($actionLabel ?? 'Volver') ?></a><?php endif; ?>
</div>
