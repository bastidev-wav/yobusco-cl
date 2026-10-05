<?php /** Selector de tema: claro | oscuro | sistema (persistente). */ ?>
<div class="relative" x-data="dropdown" @keydown.escape="close()" @click.outside="close()">
    <button type="button" class="btn-icon" @click="toggle()" :aria-expanded="open" aria-haspopup="true" aria-label="Cambiar tema">
        <span x-show="$store.theme.mode === 'dark'" x-cloak><?= icon('moon') ?></span>
        <span x-show="$store.theme.mode === 'light'" x-cloak><?= icon('sun') ?></span>
        <span x-show="$store.theme.mode === 'system'"><?= icon('circle-half-stroke') ?></span>
    </button>
    <div x-cloak x-show="open" x-transition.origin.top.right class="absolute right-0 top-full z-50 mt-2 w-44 rounded-2xl border border-line bg-surface p-1.5 shadow-pop" role="menu">
        <?php foreach ([['light', 'sun', 'Claro'], ['dark', 'moon', 'Oscuro'], ['system', 'circle-half-stroke', 'Sistema']] as [$mode, $ic, $label]): ?>
            <button type="button" role="menuitemradio" class="side-link w-full" :class="$store.theme.mode === '<?= $mode ?>' ? 'is-active' : ''" :aria-checked="$store.theme.mode === '<?= $mode ?>'" @click="$store.theme.set('<?= $mode ?>'); close()">
                <?= icon($ic, 'w-4 text-center') ?><?= $label ?>
            </button>
        <?php endforeach; ?>
    </div>
</div>
