<?php
/**
 * Paso: características de la propiedad (superficies, dormitorios, baños...). Cambian según sea
 * construcción o terreno. @var array $property @var string $propertyKind @var bool $hasRooms @var \App\Entities\Listing $listing
 */
$pr   = $property ?? [];
$land = $propertyKind === 'land';
$v    = static fn (string $k) => old($k, $pr[$k] ?? '');
?>
<div class="space-y-6">
    <div class="grid gap-4 sm:grid-cols-2">
        <?php if (! $land): ?>
            <?= component('input', ['name' => 'built_area', 'label' => 'Superficie construida (m²)', 'value' => $v('built_area'), 'attrs' => 'inputmode="decimal"', 'required' => in_array($propertyKind, ['building', 'storage'], true)]) ?>
        <?php endif; ?>
        <?= component('input', ['name' => 'land_area', 'label' => $land ? 'Superficie del terreno (m²)' : 'Superficie de terreno (m²)', 'value' => $v('land_area'), 'attrs' => 'inputmode="decimal"', 'required' => $land, 'hint' => $land ? '1 hectárea = 10.000 m²' : null]) ?>
        <?php if ($hasRooms): ?>
            <?= component('select', ['name' => 'bedrooms', 'label' => 'Dormitorios', 'options' => array_combine(range(0, 8), ['Estudio / 0', '1', '2', '3', '4', '5', '6', '7', '8+']), 'value' => $v('bedrooms'), 'placeholder' => 'Selecciona']) ?>
            <?= component('select', ['name' => 'bathrooms', 'label' => 'Baños', 'options' => array_combine(range(0, 6), ['0', '1', '2', '3', '4', '5', '6+']), 'value' => $v('bathrooms'), 'placeholder' => 'Selecciona']) ?>
        <?php endif; ?>
        <?php if (! $land): ?>
            <?= component('select', ['name' => 'parking_spots', 'label' => 'Estacionamientos', 'options' => array_combine(range(0, 6), ['0', '1', '2', '3', '4', '5', '6+']), 'value' => $v('parking_spots'), 'placeholder' => 'Selecciona']) ?>
            <?= component('select', ['name' => 'storage_units', 'label' => 'Bodegas', 'options' => array_combine(range(0, 4), ['0', '1', '2', '3', '4+']), 'value' => $v('storage_units'), 'placeholder' => 'Selecciona']) ?>
            <?= component('input', ['name' => 'year_built', 'label' => 'Año de construcción', 'type' => 'number', 'value' => $v('year_built'), 'attrs' => 'min="1800" max="' . ((int) date('Y') + 5) . '"']) ?>
            <div class="grid grid-cols-2 gap-4">
                <?= component('input', ['name' => 'floor_number', 'label' => 'Piso', 'type' => 'number', 'value' => $v('floor_number'), 'attrs' => 'min="0" max="120"']) ?>
                <?= component('input', ['name' => 'total_floors', 'label' => 'Pisos totales', 'type' => 'number', 'value' => $v('total_floors'), 'attrs' => 'min="1" max="150"']) ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($land): ?>
        <fieldset class="space-y-5 rounded-2xl border border-line p-5">
            <legend class="px-2 text-sm font-bold">Terreno y servicios</legend>
            <div class="grid gap-4 sm:grid-cols-2">
                <?= component('select', ['name' => 'topography', 'label' => 'Topografía', 'options' => \App\Services\PropertyService::TOPOGRAPHY, 'value' => $v('topography'), 'placeholder' => 'Selecciona']) ?>
                <?= component('select', ['name' => 'road_access', 'label' => 'Acceso', 'options' => \App\Services\PropertyService::ROAD_ACCESS, 'value' => $v('road_access'), 'placeholder' => 'Selecciona']) ?>
            </div>
            <div class="grid gap-2 sm:grid-cols-2">
                <?php foreach (['has_water' => 'Agua', 'has_electricity' => 'Electricidad', 'has_sewage' => 'Alcantarillado', 'utilities_feasibility' => 'Factibilidad de servicios'] as $k => $label): ?>
                    <label class="flex items-center gap-2.5 rounded-xl border border-line p-3 text-sm"><input type="checkbox" name="<?= $k ?>" value="1" <?= old($k, $pr[$k] ?? 0) ? 'checked' : '' ?>><?= esc($label) ?></label>
                <?php endforeach; ?>
            </div>
            <?= component('input', ['name' => 'rol_sii', 'label' => 'Rol de avalúo (opcional)', 'value' => $v('rol_sii'), 'hint' => 'Solo lo ves tú y el personal de moderación; no se muestra públicamente.', 'placeholder' => '123-45']) ?>
        </fieldset>
    <?php endif; ?>
</div>
