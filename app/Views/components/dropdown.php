<?php
/**
 * Menú desplegable. @var string $label (texto del botón) @var string|null $icon @var list<array{label:string,href?:string,icon?:string,danger?:bool}> $items @var string|null $align left|right
 */
$right = ($align ?? 'right') === 'right';
?>
<div class="relative" x-data="dropdown" @keydown.escape="close()" @click.outside="close()">
    <button type="button" class="btn-outline btn-sm" @click="toggle()" :aria-expanded="open" aria-haspopup="true"><?php if (! empty($icon)): ?><?= icon($icon) ?><?php endif; ?><?= esc($label) ?><?= icon('chevron-down', 'text-[9px]') ?></button>
    <div x-cloak x-show="open" x-transition.origin.top class="absolute <?= $right ? 'right-0' : 'left-0' ?> z-30 mt-2 min-w-48 rounded-2xl border border-line bg-surface p-1.5 shadow-pop" role="menu">
        <?php foreach ($items as $item): ?>
            <a href="<?= esc($item['href'] ?? '#', 'attr') ?>" role="menuitem" class="side-link <?= ! empty($item['danger']) ? '!text-danger' : '' ?>" @click="close()"><?php if (! empty($item['icon'])): ?><?= icon($item['icon'], 'w-4 text-center') ?><?php endif; ?><?= esc($item['label']) ?></a>
        <?php endforeach; ?>
    </div>
</div>
