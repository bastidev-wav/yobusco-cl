<?php
/** Paso: cobertura geográfica del servicio. @var array $serviceForm @var list<array> $communes @var \App\Entities\Listing $listing */
$sf       = $serviceForm;
$type     = old('coverage_type', $sf['coverage_type']);
$selected = array_map('intval', (array) (old('coverage_communes') ?? $sf['coverage_communes']));
?>
<div class="space-y-6" x-data="{ type: '<?= esc($type, 'js') ?>' }">
    <fieldset>
        <legend class="label">¿Hasta dónde llegas?</legend>
        <div class="grid gap-3 sm:grid-cols-2">
            <?php foreach (\App\Services\ListingDetailService::COVERAGE as $k => $label): ?>
                <label class="choice !p-4"><input type="radio" name="coverage_type" value="<?= $k ?>" x-model="type" class="mt-1"><span><span class="block text-sm font-bold"><?= esc($label) ?></span></span></label>
            <?php endforeach; ?>
        </div>
        <?php if ($e = field_error('coverage_type', $errors)): ?><p class="field-error"><?= esc($e) ?></p><?php endif; ?>
    </fieldset>

    <div x-show="type === 'radius'" x-cloak>
        <?= component('input', ['name' => 'coverage_radius_km', 'label' => 'Radio de cobertura (km)', 'type' => 'number', 'value' => old('coverage_radius_km', $sf['coverage_radius_km']), 'attrs' => 'min="1" max="2000"', 'hint' => 'Medido desde tu comuna base.']) ?>
    </div>

    <div x-show="type === 'commune' || type === 'region'" x-cloak x-data="communePicker({ communes: <?= json_attr($communes) ?>, selected: <?= json_attr($selected) ?> })">
        <label class="label" for="cpq">Comunas adicionales que cubres (opcional)</label>
        <div class="relative">
            <input id="cpq" type="search" class="input" x-model="q" placeholder="Escribe para buscar una comuna…" autocomplete="off">
            <ul x-show="results.length" x-cloak class="absolute inset-x-0 top-full z-20 mt-1 max-h-60 overflow-auto rounded-xl border border-line bg-surface p-1 shadow-pop">
                <template x-for="c in results" :key="c.id"><li><button type="button" class="w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-surface-2" @click="add(c)" x-text="c.name"></button></li></template>
            </ul>
        </div>
        <div class="mt-3 flex flex-wrap gap-2">
            <template x-for="c in chips" :key="c.id"><span class="badge-brand !py-1.5"><span x-text="c.name"></span><button type="button" class="ml-1.5" @click="remove(c.id)" :aria-label="'Quitar ' + c.name"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button><input type="hidden" name="coverage_communes[]" :value="c.id"></span></template>
        </div>
    </div>
</div>
