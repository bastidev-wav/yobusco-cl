<?php
/**
 * Botón de favorito (AJAX). @var int $id @var bool $active @var bool|null $overlay
 */
$loggedIn = is_logged_in();
?>
<div x-data="favorite({ id: <?= (int) $id ?>, active: <?= ! empty($active) ? 'true' : 'false' ?>, loggedIn: <?= $loggedIn ? 'true' : 'false' ?> })">
    <button type="button" @click.prevent="toggle()" :aria-pressed="active" aria-label="Guardar en favoritos"
            class="flex size-9 items-center justify-center rounded-full transition-all <?= ! empty($overlay) ? 'bg-surface/90 shadow-sm backdrop-blur hover:scale-110' : 'border border-line-strong bg-surface hover:bg-surface-2' ?>"
            :class="active ? 'text-danger' : 'text-muted hover:text-fg'">
        <i :class="active ? 'fa-solid fa-heart' : 'fa-regular fa-heart'" aria-hidden="true"></i>
    </button>
</div>
