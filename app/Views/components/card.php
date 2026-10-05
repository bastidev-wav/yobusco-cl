<?php /** Tarjeta contenedora. @var string|null $title @var string|null $icon @var string $body (HTML ya escapado) @var string|null $class @var string|null $actions (HTML) */ ?>
<section class="card <?= esc($class ?? '', 'attr') ?>">
    <?php if (! empty($title)): ?>
        <header class="flex items-center justify-between gap-3 border-b border-line px-5 py-4">
            <h2 class="flex items-center gap-2 text-base font-bold"><?php if (! empty($icon)): ?><span class="text-brand-ink"><?= icon($icon) ?></span><?php endif; ?><?= esc($title) ?></h2>
            <?= $actions ?? '' ?>
        </header>
    <?php endif; ?>
    <div class="p-5"><?= $body ?? '' ?></div>
</section>
