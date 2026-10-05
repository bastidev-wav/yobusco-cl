<?php /** Paso: operación (venta/arriendo). @var \App\Entities\Listing $listing @var array|null $subcategory */
$op = old('operation', $listing->type === 'PROPERTY_RENT' ? 'rent' : 'sale');
?>
<p class="mb-5 text-sm text-muted">¿Qué quieres hacer con <?= $subcategory ? 'esta propiedad (' . esc(mb_strtolower($subcategory['name'])) . ')' : 'la propiedad' ?>?</p>
<div class="grid gap-4 sm:grid-cols-2">
    <label class="choice !p-5"><input type="radio" name="operation" value="sale" class="mt-1" <?= checked('sale', $op) ?>><span class="flex items-start gap-3"><span class="mt-0.5 text-2xl text-brand-ink"><?= icon('house-circle-check') ?></span><span><span class="block text-lg font-extrabold">Vender</span><span class="text-sm text-muted">Precio en UF, CLP o USD, contribuciones y gastos comunes.</span></span></span></label>
    <label class="choice !p-5"><input type="radio" name="operation" value="rent" class="mt-1" <?= checked('rent', $op) ?>><span class="flex items-start gap-3"><span class="mt-0.5 text-2xl text-brand-ink"><?= icon('key') ?></span><span><span class="block text-lg font-extrabold">Arrendar</span><span class="text-sm text-muted">Arriendo mensual, garantía, contrato mínimo y mascotas.</span></span></span></label>
</div>
<?php if ($e = field_error('operation', $errors)): ?><p class="field-error"><?= esc($e) ?></p><?php endif; ?>
