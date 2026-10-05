<?php
/**
 * Pestañas como enlaces (navegación real). @var list<array{label:string,url:string,active?:bool,count?:int|null}> $items
 */
?>
<div class="scroll-x border-b border-line" role="tablist">
    <?php foreach ($items as $item): $active = ! empty($item['active']); ?>
        <a href="<?= esc($item['url'], 'attr') ?>" role="tab" aria-selected="<?= $active ? 'true' : 'false' ?>"
           class="-mb-px inline-flex items-center gap-2 border-b-2 px-4 py-3 text-sm font-semibold <?= $active ? 'border-brand text-fg' : 'border-transparent text-muted hover:text-fg' ?>">
            <?= esc($item['label']) ?><?php if (isset($item['count'])): ?><span class="badge-neutral"><?= (int) $item['count'] ?></span><?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>
