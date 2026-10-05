<?php
/**
 * Paso: características adicionales de la propiedad.
 * @var array $property @var array<string, list<string>> $featureGroups @var list<string> $selectedFeatures @var string $propertyKind @var \App\Enums\ListingType $type
 */
$pr    = $property ?? [];
$land  = $propertyKind === 'land';
$rent  = $type === \App\Enums\ListingType::PROPERTY_RENT;
$v     = static fn (string $k) => old($k, $pr[$k] ?? '');
$sel   = (array) (old('features') ?? $selectedFeatures);
?>
<div class="space-y-7">
    <?php if (! $land): ?>
        <fieldset class="space-y-4 rounded-2xl border border-line p-5">
            <legend class="px-2 text-sm font-bold">Detalles</legend>
            <div class="grid gap-4 sm:grid-cols-2">
                <?= component('select', ['name' => 'orientation', 'label' => 'Orientación', 'options' => \App\Services\PropertyService::ORIENTATIONS, 'value' => $v('orientation'), 'placeholder' => 'Sin especificar']) ?>
                <?= component('select', ['name' => 'condition_state', 'label' => 'Estado', 'options' => \App\Services\PropertyService::CONDITIONS, 'value' => $v('condition_state'), 'placeholder' => 'Sin especificar']) ?>
                <?= component('input', ['name' => 'terrace_area', 'label' => 'Superficie de terraza (m²)', 'value' => $v('terrace_area'), 'attrs' => 'inputmode="decimal"']) ?>
                <?= component('input', ['name' => 'available_from', 'label' => 'Disponible desde', 'type' => 'date', 'value' => $v('available_from')]) ?>
            </div>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                <?php foreach (['has_terrace' => 'Terraza', 'has_garden' => 'Jardín', 'has_pool' => 'Piscina', 'furnished' => 'Amoblada'] as $k => $label): ?>
                    <label class="flex items-center gap-2.5 rounded-xl border border-line p-3 text-sm"><input type="checkbox" name="<?= $k ?>" value="1" <?= old($k, $pr[$k] ?? 0) ? 'checked' : '' ?>><?= esc($label) ?></label>
                <?php endforeach; ?>
            </div>
            <?php if ($rent): ?>
                <?= component('select', ['name' => 'pets_allowed', 'label' => 'Mascotas', 'options' => ['yes' => 'Se permiten', 'no' => 'No se permiten', 'negotiable' => 'A convenir'], 'value' => $v('pets_allowed'), 'placeholder' => 'Sin especificar']) ?>
            <?php endif; ?>
        </fieldset>
    <?php else: ?>
        <?= component('input', ['name' => 'available_from', 'label' => 'Disponible desde', 'type' => 'date', 'value' => $v('available_from')]) ?>
    <?php endif; ?>

    <?php foreach ($featureGroups as $group => $keys): ?>
        <fieldset>
            <legend class="mb-3 text-sm font-bold"><?= esc($group) ?></legend>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                <?php foreach ($keys as $key): [$label] = \App\Services\PropertyService::FEATURES[$key]; ?>
                    <label class="flex items-center gap-2.5 rounded-xl border border-line p-3 text-sm has-[:checked]:border-brand has-[:checked]:bg-brand-soft"><input type="checkbox" name="features[]" value="<?= esc($key, 'attr') ?>" <?= in_array($key, $sel, true) ? 'checked' : '' ?>><?= esc($label) ?></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
    <?php endforeach; ?>
</div>
