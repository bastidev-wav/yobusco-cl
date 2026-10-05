<?php
/**
 * Buscador con autocompletado (combobox accesible).
 * @var string $size lg|sm @var string|null $value @var string|null $placeholder @var string|null $id @var string|null $action
 */
$id          = 'sb_' . ($id ?? 'main');
$size        = $size ?? 'lg';
$placeholder = $placeholder ?? 'Ej: casa en arriendo en Concepción';
$large       = $size === 'lg';
?>
<form action="<?= esc($action ?? site_url('buscar'), 'attr') ?>" method="get" role="search" class="relative w-full"
      x-data="searchSuggest({ url: '<?= site_url('api/sugerencias') ?>', value: <?= json_attr((string) ($value ?? '')) ?> })" @click.outside="close()" @keydown.escape="close()">
    <label for="<?= $id ?>" class="sr-only">¿Qué estás buscando?</label>
    <div class="flex items-center gap-2 rounded-2xl border border-line-strong bg-surface shadow-card focus-within:border-brand focus-within:ring-4 focus-within:ring-brand/20 <?= $large ? 'p-2 sm:p-2.5' : 'p-1' ?>">
        <span class="<?= $large ? 'pl-3 text-lg' : 'pl-2.5' ?> text-muted"><?= icon('magnifying-glass') ?></span>
        <input id="<?= $id ?>" name="q" type="search" autocomplete="off" x-model="q" @input="onInput()" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter="onEnter($event)"
               role="combobox" aria-autocomplete="list" :aria-expanded="open" aria-controls="<?= $id ?>_list" placeholder="<?= esc($placeholder, 'attr') ?>" maxlength="150"
               class="min-w-0 flex-1 bg-transparent px-1 text-fg outline-none placeholder:text-muted/70 <?= $large ? 'py-3 text-base sm:text-lg' : 'py-1.5 text-sm' ?>">
        <button type="submit" class="<?= $large ? 'btn-primary btn-lg !rounded-xl' : 'btn-primary btn-sm' ?>"><span class="hidden sm:inline">Buscar</span><span class="sm:hidden"><?= icon('arrow-right') ?></span></button>
    </div>

    <ul x-cloak x-show="open" x-transition id="<?= $id ?>_list" role="listbox" class="absolute inset-x-0 top-full z-30 mt-2 max-h-96 overflow-auto rounded-2xl border border-line bg-surface p-1.5 text-left shadow-pop">
        <template x-for="(item, i) in items" :key="item.url + i">
            <li role="option" :aria-selected="i === active">
                <a :href="item.url" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm" :class="i === active ? 'bg-brand-soft' : 'hover:bg-surface-2'">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-surface-2 text-brand-ink"><i :class="iconFor(item.type)" aria-hidden="true"></i></span>
                    <span class="min-w-0 flex-1"><span class="block truncate font-semibold text-fg" x-text="item.label"></span><span class="block truncate text-xs text-muted" x-text="item.hint"></span></span>
                </a>
            </li>
        </template>
    </ul>
</form>
