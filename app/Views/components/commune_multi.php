<?php
/**
 * Selector múltiple de comunas con búsqueda (sin tildes). Envía name[] por cada comuna elegida.
 * @var string $name @var list<int> $selected @var list<array<string,mixed>> $communes @var string|null $label
 */
$items = array_map(static fn (array $c): array => ['id' => (int) $c['id'], 'name' => $c['name'], 'region' => $c['region_name'] ?? ''], array_values($communes));
$uid   = 'cm_' . substr(md5($name . count($items)), 0, 6);
?>
<div x-data="{
        q: '', all: <?= json_attr($items) ?>, sel: <?= json_attr(array_map('intval', $selected ?? [])) ?>,
        norm(s) { return String(s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); },
        get found() { const t = this.norm(this.q.trim()); return t ? this.all.filter(c => !this.sel.includes(c.id) && this.norm(c.name).includes(t)).slice(0, 8) : []; },
        label(id) { const c = this.all.find(x => x.id === id); return c ? c.name : id; },
        add(id) { if (!this.sel.includes(id)) this.sel.push(id); this.q = ''; },
        remove(id) { this.sel = this.sel.filter(x => x !== id); }
     }">
    <?php if (! empty($label)): ?><label class="label" for="<?= $uid ?>"><?= esc($label) ?></label><?php endif; ?>
    <div class="relative">
        <input id="<?= $uid ?>" type="search" class="input" placeholder="Busca una comuna y agrégala…" x-model="q" autocomplete="off" @keydown.enter.prevent="found.length && add(found[0].id)" aria-autocomplete="list">
        <ul x-cloak x-show="found.length" class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-xl border border-line bg-surface p-1 shadow-pop" role="listbox">
            <template x-for="c in found" :key="c.id"><li><button type="button" class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-sm hover:bg-surface-2" @click="add(c.id)" role="option"><span x-text="c.name"></span><span class="text-xs text-muted" x-text="c.region"></span></button></li></template>
        </ul>
    </div>
    <ul class="mt-2 flex flex-wrap gap-2" aria-live="polite">
        <template x-for="id in sel" :key="id"><li class="chip !border-brand !bg-brand-soft"><span x-text="label(id)"></span><button type="button" class="ml-1 text-muted hover:text-danger" @click="remove(id)" :aria-label="'Quitar ' + label(id)"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button><input type="hidden" name="<?= esc($name, 'attr') ?>[]" :value="id"></li></template>
    </ul>
    <p class="hint" x-show="!sel.length">Aún no has agregado comunas.</p>
</div>
