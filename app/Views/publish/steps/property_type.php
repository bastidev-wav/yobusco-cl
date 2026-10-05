<?php
/** Paso: tipo de propiedad. @var list<array> $categories @var array<int, list<array>> $subsByCategory @var \App\Entities\Listing $listing */
$cat  = $categories[0] ?? null;
$subs = $cat ? ($subsByCategory[$cat['id']] ?? []) : [];
$icons = [];
foreach (($cat['subs'] ?? []) as $s) { $icons[(int) $s['id']] = $s['icon']; }
$current = (int) old('subcategory_id', $listing->subcategory_id);
?>
<p class="mb-5 text-sm text-muted">¿Qué tipo de propiedad es?</p>
<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    <?php foreach ($subs as $s): ?>
        <label class="choice !p-4"><input type="radio" name="subcategory_id" value="<?= (int) $s['id'] ?>" class="mt-1" <?= checked($s['id'], $current) ?> required>
            <span class="flex items-center gap-3 font-bold"><span class="text-brand-ink"><?= icon($icons[$s['id']] ?? 'house') ?></span><?= esc($s['name']) ?></span></label>
    <?php endforeach; ?>
</div>
<?php if ($e = field_error('subcategory_id', $errors)): ?><p class="field-error"><?= esc($e) ?></p><?php endif; ?>
