<?php
/**
 * Migas de pan. @var list<array{label:string,url?:string}> $items
 */
?>
<nav aria-label="Migas de pan" class="text-sm text-muted">
    <ol class="flex flex-wrap items-center gap-1.5">
        <li><a href="<?= site_url() ?>" class="hover:text-fg"><?= icon('house') ?><span class="sr-only">Inicio</span></a></li>
        <?php foreach ($items as $i => $item): $last = $i === array_key_last($items); ?>
            <li class="flex items-center gap-1.5"><?= icon('chevron-right', 'text-[9px] opacity-60') ?>
                <?php if (! $last && ! empty($item['url'])): ?><a href="<?= esc($item['url'], 'attr') ?>" class="hover:text-fg"><?= esc($item['label']) ?></a>
                <?php else: ?><span class="font-semibold text-fg" <?= $last ? 'aria-current="page"' : '' ?>><?= esc($item['label']) ?></span><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</nav>
