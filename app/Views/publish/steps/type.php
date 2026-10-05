<?php /** Paso: tipo (flujo general). @var list<\App\Enums\ListingType> $typeOptions @var \App\Entities\Listing $listing */ ?>
<p class="mb-5 text-sm text-muted">Elige el tipo de publicación. Podrás cambiarlo mientras completas el asistente.</p>
<div class="grid gap-3 sm:grid-cols-2">
    <?php foreach ($typeOptions as $t): ?>
        <label class="choice">
            <input type="radio" name="type" value="<?= $t->value ?>" class="mt-1" <?= checked($t->value, old('type', $listing->type)) ?> required>
            <span class="flex items-start gap-3"><span class="mt-0.5 text-lg text-brand-ink"><?= icon($t->icon()) ?></span><span><span class="block font-bold"><?= esc($t->label()) ?></span><span class="block text-sm text-muted"><?= esc($t->description()) ?></span></span></span>
        </label>
    <?php endforeach; ?>
</div>
<?php if ($e = field_error('type', $errors)): ?><p class="field-error"><?= esc($e) ?></p><?php endif; ?>
