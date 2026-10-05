<?php
/**
 * Drawer lateral (se abre con un `x-data="modal"` padre). @var string $title @var string $body (HTML) @var string|null $side left|right
 */
$right = ($side ?? 'right') === 'right';
?>
<template x-teleport="body">
    <div x-cloak x-show="open" class="fixed inset-0 z-[70]" role="dialog" aria-modal="true" aria-label="<?= esc($title, 'attr') ?>" @keydown.escape.window="hide()">
        <div class="absolute inset-0 bg-black/50" @click="hide()" x-transition.opacity></div>
        <aside x-show="open" x-transition:enter="transition duration-200" x-transition:enter-start="<?= $right ? 'translate-x-full' : '-translate-x-full' ?>" x-transition:enter-end="translate-x-0"
               x-transition:leave="transition duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="<?= $right ? 'translate-x-full' : '-translate-x-full' ?>"
               class="absolute inset-y-0 <?= $right ? 'right-0' : 'left-0' ?> w-full max-w-md overflow-y-auto bg-surface p-6 shadow-pop">
            <div class="mb-5 flex items-center justify-between"><h2 class="text-lg font-bold"><?= esc($title) ?></h2><button type="button" class="btn-icon" @click="hide()" aria-label="Cerrar"><?= icon('xmark') ?></button></div>
            <?= $body ?>
        </aside>
    </div>
</template>
