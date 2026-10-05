<?php
/**
 * Modal accesible. Se abre desde un `x-data="modal"` padre con `show()`.
 * Uso:  <div x-data="modal"> <button @click="show()">Abrir</button> <?= component('modal', ['title' => 'Título', 'body' => $html]) ?> </div>
 * @var string $title @var string $body (HTML ya escapado) @var string|null $size sm|md|lg @var string|null $footer (HTML)
 */
$width = ['sm' => 'max-w-md', 'md' => 'max-w-xl', 'lg' => 'max-w-3xl'][$size ?? 'md'] ?? 'max-w-xl';
?>
<template x-teleport="body">
    <div x-cloak x-show="open" class="fixed inset-0 z-[70] flex items-end justify-center p-0 sm:items-center sm:p-6" role="dialog" aria-modal="true" aria-label="<?= esc($title, 'attr') ?>" @keydown.escape.window="hide()">
        <div class="absolute inset-0 bg-black/60" @click="hide()" x-transition.opacity></div>
        <div x-show="open" x-transition class="relative max-h-[92vh] w-full <?= $width ?> overflow-y-auto rounded-t-3xl bg-surface shadow-pop sm:rounded-3xl">
            <header class="sticky top-0 flex items-center justify-between border-b border-line bg-surface px-6 py-4">
                <h2 class="text-lg font-bold"><?= esc($title) ?></h2>
                <button type="button" class="btn-icon -mr-2" @click="hide()" aria-label="Cerrar"><?= icon('xmark') ?></button>
            </header>
            <div class="p-6"><?= $body ?></div>
            <?php if (! empty($footer)): ?><footer class="border-t border-line px-6 py-4"><?= $footer ?></footer><?php endif; ?>
        </div>
    </div>
</template>
