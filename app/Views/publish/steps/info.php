<?php
/**
 * Paso: información (título, descripción, detalles del producto y atributos por tipo).
 * @var \App\Entities\Listing $listing @var array $productForm @var list<array> $schema @var array<string,string|null> $attributes @var \App\Enums\ListingType $type
 */
$cfg = platform();
$tags = old('tags', implode(', ', $listing->tags ?? []));
?>
<div class="space-y-6">
    <?= component('input', ['name' => 'title', 'label' => 'Título', 'value' => old('title', $listing->title), 'required' => true, 'placeholder' => $type === \App\Enums\ListingType::PRODUCT ? 'Ej: Cámara Sony A7III con lente 28-70' : 'Escribe un título claro y específico', 'hint' => 'Incluye lo más importante: qué es, marca/modelo y característica clave. Entre ' . $cfg->titleMinLength . ' y ' . $cfg->titleMaxLength . ' caracteres.', 'attrs' => 'maxlength="' . $cfg->titleMaxLength . '"', 'errors' => $errors]) ?>
    <?= component('textarea', ['name' => 'description', 'label' => 'Descripción', 'value' => old('description', $listing->description), 'required' => true, 'max' => $cfg->descriptionMaxLength, 'rows' => 7, 'hint' => 'Describe el estado, medidas, detalles y condiciones. No incluyas teléfonos ni correos: ocultamos esos datos y te contactan por el chat de YoBusco.']) ?>

    <?php if ($type === \App\Enums\ListingType::PRODUCT): $p = $productForm; ?>
        <fieldset class="space-y-5 rounded-2xl border border-line p-5">
            <legend class="px-2 text-sm font-bold">Detalles del producto</legend>
            <div class="grid gap-4 sm:grid-cols-2">
                <?= component('select', ['name' => 'item_condition', 'label' => 'Estado', 'options' => \App\Services\ListingDetailService::CONDITIONS, 'value' => old('item_condition', $p['item_condition']), 'required' => true]) ?>
                <?= component('select', ['name' => 'deal_type', 'label' => 'Tipo de oferta', 'options' => \App\Services\ListingDetailService::DEAL_TYPES, 'value' => old('deal_type', $p['deal_type']), 'required' => true]) ?>
                <?= component('input', ['name' => 'brand', 'label' => 'Marca', 'value' => old('brand', $p['brand'])]) ?>
                <?= component('input', ['name' => 'model', 'label' => 'Modelo', 'value' => old('model', $p['model'])]) ?>
                <?= component('input', ['name' => 'quantity', 'label' => 'Cantidad', 'type' => 'number', 'value' => old('quantity', $p['quantity']), 'attrs' => 'min="1" max="9999"']) ?>
                <?= component('select', ['name' => 'shipping', 'label' => 'Entrega', 'options' => \App\Services\ListingDetailService::SHIPPING, 'value' => old('shipping', $p['shipping'])]) ?>
            </div>
            <?= component('input', ['name' => 'trade_wanted', 'label' => 'Si aceptas permuta: ¿qué recibirías a cambio?', 'value' => old('trade_wanted', $p['trade_wanted']), 'placeholder' => 'Ej: notebook, bicicleta de montaña…']) ?>
            <?= component('input', ['name' => 'warranty_text', 'label' => 'Garantía (opcional)', 'value' => old('warranty_text', $p['warranty_text']), 'placeholder' => 'Ej: 3 meses de garantía']) ?>
        </fieldset>
    <?php endif; ?>

    <?php if ($schema !== []): ?>
        <fieldset class="space-y-5 rounded-2xl border border-line p-5">
            <legend class="px-2 text-sm font-bold">Detalles adicionales</legend>
            <div class="grid gap-4 sm:grid-cols-2">
                <?php foreach ($schema as $f):
                    $key = $f['key']; $val = old('attr.' . $key, $attributes[$key] ?? ''); $err = $errors[$key] ?? ''; ?>
                    <?php if ($f['type'] === 'bool'): ?>
                        <label class="flex items-center gap-2.5 rounded-xl border border-line p-3 text-sm sm:col-span-2"><input type="checkbox" name="attr[<?= esc($key, 'attr') ?>]" value="1" <?= $val === '1' || $val === 1 ? 'checked' : '' ?>><?= esc($f['label']) ?></label>
                    <?php elseif ($f['type'] === 'select'): ?>
                        <div><label class="label" for="a_<?= esc($key, 'attr') ?>"><?= esc($f['label']) ?></label><select id="a_<?= esc($key, 'attr') ?>" name="attr[<?= esc($key, 'attr') ?>]" class="select"><option value="">—</option><?php foreach ($f['options'] as $ok => $ol): ?><option value="<?= esc($ok, 'attr') ?>" <?= selected($ok, $val) ?>><?= esc($ol) ?></option><?php endforeach; ?></select><?php if ($err): ?><p class="field-error"><?= esc($err) ?></p><?php endif; ?></div>
                    <?php else: ?>
                        <div><label class="label" for="a_<?= esc($key, 'attr') ?>"><?= esc($f['label']) ?></label><input id="a_<?= esc($key, 'attr') ?>" name="attr[<?= esc($key, 'attr') ?>]" type="<?= $f['type'] === 'number' ? 'number' : 'text' ?>" value="<?= esc((string) $val, 'attr') ?>" class="input" <?= isset($f['min']) ? 'min="' . (int) $f['min'] . '"' : '' ?> <?= isset($f['max']) ? 'max="' . (int) $f['max'] . '"' : '' ?>><?php if (! empty($f['help'])): ?><p class="hint"><?= esc($f['help']) ?></p><?php endif; ?><?php if ($err): ?><p class="field-error"><?= esc($err) ?></p><?php endif; ?></div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </fieldset>
    <?php endif; ?>

    <?= component('input', ['name' => 'tags', 'label' => 'Etiquetas (opcional)', 'value' => $tags, 'hint' => 'Separadas por coma. Ayudan a que te encuentren. Máximo ' . $cfg->maxTags . '.', 'placeholder' => 'ej: mirrorless, 4k, fotografía']) ?>
</div>
