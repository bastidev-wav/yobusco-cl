<?php /** Encabezado de página. @var string $title @var string|null $subtitle @var string|null $actions (HTML) @var array|null $breadcrumb */ ?>
<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0">
        <?php if (! empty($breadcrumb)): ?><div class="mb-2"><?= component('breadcrumb', ['items' => $breadcrumb]) ?></div><?php endif; ?>
        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl"><?= esc($title) ?></h1>
        <?php if (! empty($subtitle)): ?><p class="mt-1 text-sm text-muted"><?= esc($subtitle) ?></p><?php endif; ?>
    </div>
    <?php if (! empty($actions)): ?><div class="flex shrink-0 flex-wrap gap-2"><?= $actions ?></div><?php endif; ?>
</div>
