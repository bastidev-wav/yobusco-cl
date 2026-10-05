<?php /** Paso: requisitos (solicitud). @var array $requestForm @var \App\Entities\Listing $listing @var array<string,string|null> $attributes */
$lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', (string) old('requirements', $requestForm['requirements']))));
?>
<div class="space-y-6" x-data="lineList({ lines: <?= json_attr($lines) ?>, max: 15 })">
    <div>
        <p class="label">Requisitos o condiciones (opcional)</p>
        <p class="hint mb-3">Escribe cada requisito en una línea. Se usan para calcular qué tan bien coincide cada oferta con tu solicitud.</p>
        <div class="space-y-2"><template x-for="(l, i) in lines" :key="i"><div class="flex gap-2"><input type="text" class="input" x-model="lines[i]" maxlength="160" placeholder="Ej: Con experiencia en bodas, entrega en 2 semanas"><button type="button" class="btn-icon shrink-0" @click="remove(i)" aria-label="Quitar requisito"><?= icon('trash') ?></button></div></template></div>
        <button type="button" class="btn-ghost btn-sm mt-2" @click="add()" x-show="lines.length < max"><?= icon('plus') ?>Agregar requisito</button>
        <input type="hidden" name="requirements" :value="joined">
    </div>

    <?php if (($requestForm['target_kind'] ?? '') === 'property'): ?>
        <fieldset class="space-y-4 rounded-2xl border border-line p-5">
            <legend class="px-2 text-sm font-bold">Requisitos de la propiedad</legend>
            <div class="grid gap-4 sm:grid-cols-2">
                <?= component('input', ['name' => 'req_bedrooms', 'label' => 'Dormitorios (mínimo)', 'type' => 'number', 'value' => old('req_bedrooms', $attributes['req_bedrooms'] ?? ''), 'attrs' => 'min="0" max="20"']) ?>
                <?= component('input', ['name' => 'req_bathrooms', 'label' => 'Baños (mínimo)', 'type' => 'number', 'value' => old('req_bathrooms', $attributes['req_bathrooms'] ?? ''), 'attrs' => 'min="0" max="20"']) ?>
                <?= component('input', ['name' => 'req_parking', 'label' => 'Estacionamientos (mínimo)', 'type' => 'number', 'value' => old('req_parking', $attributes['req_parking'] ?? ''), 'attrs' => 'min="0" max="10"']) ?>
                <?= component('input', ['name' => 'req_area_min', 'label' => 'Superficie mínima (m²)', 'type' => 'number', 'value' => old('req_area_min', $attributes['req_area_min'] ?? ''), 'attrs' => 'min="0"']) ?>
            </div>
        </fieldset>
    <?php endif; ?>
</div>
