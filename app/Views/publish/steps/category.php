<?php
/**
 * Paso: categoría y subcategoría (dependientes). En solicitudes de propiedad se elige además la operación.
 * @var list<array> $categories @var array<int, list<array>> $subsByCategory @var \App\Entities\Listing $listing
 */
$propCat  = array_values(array_filter($categories, static fn (array $c): bool => $c['slug'] === 'propiedades'))[0]['id'] ?? 0;
$isRequest = $listing->isRequest();
$reqForm  = $requestForm ?? [];
?>
<div x-data="categoryPicker({ subs: <?= json_attr($subsByCategory) ?>, category: '<?= (int) old('category_id', $listing->category_id) ?: '' ?>', subcategory: '<?= (int) old('subcategory_id', $listing->subcategory_id) ?: '' ?>' })" class="space-y-6">
    <div>
        <label class="label" for="cat">Categoría <span class="text-danger" aria-hidden="true">*</span></label>
        <select id="cat" name="category_id" class="select <?= field_error('category_id', $errors) ? 'input-invalid' : '' ?>" x-model="category" @change="onCategoryChange()" required>
            <option value="">Selecciona una categoría</option>
            <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"><?= esc($c['name']) ?></option><?php endforeach; ?>
        </select>
        <?php if ($e = field_error('category_id', $errors)): ?><p class="field-error"><?= esc($e) ?></p><?php endif; ?>
    </div>

    <div x-show="options.length" x-cloak>
        <p class="label">Subcategoría <span class="text-danger" aria-hidden="true">*</span></p>
        <div class="grid gap-2 sm:grid-cols-2">
            <template x-for="s in options" :key="s.id">
                <label class="choice !p-3"><input type="radio" name="subcategory_id" :value="s.id" x-model="subcategory" class="mt-0.5"><span class="text-sm font-semibold" x-text="s.name"></span></label>
            </template>
        </div>
        <?php if ($e = field_error('subcategory_id', $errors)): ?><p class="field-error"><?= esc($e) ?></p><?php endif; ?>
    </div>

    <?php if ($isRequest): ?>
        <div x-show="category === '<?= (int) $propCat ?>'" x-cloak>
            <p class="label">¿Qué quieres hacer con la propiedad?</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="choice"><input type="radio" name="property_operation" value="buy" class="mt-1" <?= checked('buy', old('property_operation', $reqForm['property_operation'] ?? '')) ?>><span><span class="block font-bold">Comprar</span><span class="text-sm text-muted">Busco una propiedad para comprar.</span></span></label>
                <label class="choice"><input type="radio" name="property_operation" value="rent" class="mt-1" <?= checked('rent', old('property_operation', $reqForm['property_operation'] ?? '')) ?>><span><span class="block font-bold">Arrendar</span><span class="text-sm text-muted">Busco una propiedad para arrendar.</span></span></label>
            </div>
        </div>
    <?php endif; ?>
</div>
