<?php /** Encabezado de sección de la portada. @var string $title @var string|null $subtitle @var string|null $href @var string|null $linkLabel */ ?>
<div class="mb-6 flex items-end justify-between gap-4">
    <div>
        <h2 class="section-title"><?= esc($title) ?></h2>
        <?php if (! empty($subtitle)): ?><p class="mt-1 text-sm text-muted sm:text-base"><?= esc($subtitle) ?></p><?php endif; ?>
    </div>
    <?php if (! empty($href)): ?><a href="<?= esc($href, 'attr') ?>" class="hidden shrink-0 items-center gap-1.5 text-sm font-bold text-brand-ink hover:underline sm:inline-flex"><?= esc($linkLabel ?? 'Ver todo') ?><?= icon('arrow-right') ?></a><?php endif; ?>
</div>
