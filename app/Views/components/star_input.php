<?php
/**
 * Selector de estrellas accesible (radios reales). @var string $name @var string $label @var int|string|null $value @var bool $required @var string $size sm|lg
 */
$value = (int) (array_key_exists('value', get_defined_vars()) && $value !== null && $value !== '' ? $value : old($name));
$size  = ($size ?? 'sm') === 'lg' ? 'text-3xl' : 'text-xl';
$error = field_error($name);
$words = [1 => 'Muy malo', 2 => 'Malo', 3 => 'Regular', 4 => 'Bueno', 5 => 'Excelente'];
?>
<fieldset x-data="{ value: <?= $value ?>, hover: 0 }">
    <legend class="label"><?= esc($label) ?><?php if (! empty($required)): ?> <span class="text-danger" aria-hidden="true">*</span><?php else: ?> <span class="font-normal text-muted">(opcional)</span><?php endif; ?></legend>
    <div class="flex items-center gap-1" @mouseleave="hover = 0">
        <?php for ($i = 1; $i <= 5; $i++): ?>
            <label class="cursor-pointer rounded p-0.5 focus-within:ring-2 focus-within:ring-brand" @mouseenter="hover = <?= $i ?>">
                <input type="radio" class="sr-only" name="<?= esc($name, 'attr') ?>" value="<?= $i ?>" x-model.number="value" <?= $value === $i ? 'checked' : '' ?> <?= ! empty($required) && $i === 1 ? 'required' : '' ?>>
                <span class="sr-only"><?= $i ?> de 5: <?= $words[$i] ?></span>
                <i class="<?= $size ?> fa-star" :class="(hover || value) >= <?= $i ?> ? 'fa-solid text-brand' : 'fa-regular text-line-strong'" aria-hidden="true"></i>
            </label>
        <?php endfor; ?>
        <span class="ml-2 text-sm font-semibold text-muted" x-text="({1:'Muy malo',2:'Malo',3:'Regular',4:'Bueno',5:'Excelente'})[hover || value] || ''"></span>
    </div>
    <?php if ($error): ?><p class="field-error" role="alert"><?= esc($error) ?></p><?php endif; ?>
</fieldset>
