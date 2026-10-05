<?php
/**
 * Paso: precio (productos, propiedades, servicios).
 * @var \App\Entities\Listing $listing @var \App\Enums\ListingType $type @var array|null $property @var array $serviceForm
 */
$isProperty = $type->isProperty();
$isRent     = $type === \App\Enums\ListingType::PROPERTY_RENT;
$currencies = ($isProperty || $type === \App\Enums\ListingType::PRODUCT) ? ['CLP' => 'Pesos (CLP)', 'UF' => 'UF', 'USD' => 'Dólares (USD)'] : ['CLP' => 'Pesos (CLP)'];
$modes      = $type === \App\Enums\ListingType::SERVICE
    ? ['from' => 'Precio desde', 'fixed' => 'Precio fijo', 'negotiable' => 'Negociable', 'on_request' => 'Cotizar según el caso']
    : ['fixed' => 'Precio fijo', 'negotiable' => 'Negociable', 'on_request' => 'Consultar precio', 'free' => 'Gratis'];
$mode       = old('price_mode', $listing->price_mode ?: array_key_first($modes));
$pr         = $property ?? [];
?>
<div x-data="priceForm({ mode: '<?= esc($mode, 'js') ?>', currency: '<?= esc(old('currency', $listing->currency), 'js') ?>', price: '<?= $listing->price !== null ? (int) $listing->price : '' ?>', ufValue: <?= (float) service('currency')->ufValue() ?>, usdValue: <?= (float) service('currency')->usdValue() ?> })" class="space-y-6">
    <fieldset>
        <legend class="label">¿Cómo quieres mostrar el precio?</legend>
        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
            <?php foreach ($modes as $k => $label): ?><label class="choice !p-3"><input type="radio" name="price_mode" value="<?= $k ?>" x-model="mode" class="mt-0.5"><span class="text-sm font-semibold"><?= esc($label) ?></span></label><?php endforeach; ?>
        </div>
    </fieldset>

    <div x-show="needsPrice" x-cloak class="grid gap-4 sm:grid-cols-[1fr_12rem]">
        <div>
            <label class="label" for="price"><?= $isRent ? 'Arriendo mensual' : ($type === \App\Enums\ListingType::SERVICE ? 'Precio desde' : 'Precio') ?> <span class="text-danger" aria-hidden="true">*</span></label>
            <input id="price" name="price" inputmode="numeric" class="input <?= field_error('price', $errors) ? 'input-invalid' : '' ?>" x-model="price" @input="format()" autocomplete="off" placeholder="0">
            <?php if ($e = field_error('price', $errors)): ?><p class="field-error"><?= esc($e) ?></p><?php endif; ?>
            <p class="hint" x-show="clpEquivalent" x-cloak>Equivale a aproximadamente <strong x-text="clpEquivalent"></strong> (según el valor vigente).</p>
        </div>
        <div>
            <label class="label" for="currency">Moneda</label>
            <select id="currency" name="currency" class="select" x-model="currency"><?php foreach ($currencies as $k => $label): ?><option value="<?= $k ?>"><?= esc($label) ?></option><?php endforeach; ?></select>
        </div>
    </div>

    <?php if ($type === \App\Enums\ListingType::SERVICE): ?>
        <?= component('input', ['name' => 'price_unit', 'label' => 'Unidad del precio (opcional)', 'value' => old('price_unit', $serviceForm['price_unit']), 'placeholder' => 'Ej: por hora, por evento, por proyecto', 'attrs' => 'maxlength="40"']) ?>
    <?php endif; ?>

    <?php if ($isProperty): ?>
        <fieldset class="space-y-4 rounded-2xl border border-line p-5">
            <legend class="px-2 text-sm font-bold">Gastos y condiciones</legend>
            <div class="grid gap-4 sm:grid-cols-2">
                <?php if (! in_array($propertyKind ?? 'building', ['land'], true)): ?>
                    <?= component('input', ['name' => 'common_expenses', 'label' => 'Gastos comunes (CLP/mes)', 'value' => old('common_expenses', $pr['common_expenses'] ?? ''), 'attrs' => 'inputmode="numeric"', 'prefix' => '$']) ?>
                <?php endif; ?>
                <?= component('input', ['name' => 'property_tax', 'label' => 'Contribuciones (CLP)', 'value' => old('property_tax', $pr['property_tax'] ?? ''), 'attrs' => 'inputmode="numeric"', 'prefix' => '$']) ?>
                <?php if ($isRent): ?>
                    <?= component('input', ['name' => 'deposit_months', 'label' => 'Garantía (meses de arriendo)', 'value' => old('deposit_months', $pr['deposit_months'] ?? ''), 'attrs' => 'inputmode="decimal"']) ?>
                    <?= component('input', ['name' => 'min_contract_months', 'label' => 'Contrato mínimo (meses)', 'value' => old('min_contract_months', $pr['min_contract_months'] ?? ''), 'type' => 'number', 'attrs' => 'min="1" max="120"']) ?>
                <?php endif; ?>
            </div>
        </fieldset>
    <?php endif; ?>
</div>
