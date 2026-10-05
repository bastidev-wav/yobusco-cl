<?php
/**
 * Campo de texto con etiqueta, ayuda y error.
 * @var string $name @var string $label @var string $type @var mixed $value @var bool $required @var string|null $hint
 * @var string|null $placeholder @var string|null $autocomplete @var string|null $error @var string|null $id @var string|null $attrs @var string|null $prefix
 */
$id    = $id ?? 'f_' . preg_replace('/[^a-z0-9_]/i', '_', $name);
$value = array_key_exists('value', get_defined_vars()) ? $value : old($name);
$error = $error ?? field_error($name, $errors ?? null);
$type  = $type ?? 'text';
?>
<div>
    <?php if (! empty($label)): ?>
        <label for="<?= $id ?>" class="label"><?= esc($label) ?><?php if (! empty($required)): ?> <span class="text-danger" aria-hidden="true">*</span><?php endif; ?></label>
    <?php endif; ?>
    <div class="relative">
        <?php if (! empty($prefix)): ?><span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-sm font-semibold text-muted"><?= esc($prefix) ?></span><?php endif; ?>
        <input id="<?= $id ?>" name="<?= esc($name, 'attr') ?>" type="<?= esc($type, 'attr') ?>" value="<?= esc((string) $value, 'attr') ?>"
               class="input <?= $error ? 'input-invalid' : '' ?> <?= ! empty($prefix) ? 'pl-8' : '' ?>"
               <?= ! empty($required) ? 'required' : '' ?> <?= ! empty($placeholder) ? 'placeholder="' . esc($placeholder, 'attr') . '"' : '' ?>
               <?= ! empty($autocomplete) ? 'autocomplete="' . esc($autocomplete, 'attr') . '"' : '' ?>
               <?= $error ? 'aria-invalid="true" aria-describedby="' . $id . '_err"' : (! empty($hint) ? 'aria-describedby="' . $id . '_hint"' : '') ?>
               <?= $attrs ?? '' ?>>
    </div>
    <?php if ($error): ?><p id="<?= $id ?>_err" class="field-error" role="alert"><?= esc($error) ?></p>
    <?php elseif (! empty($hint)): ?><p id="<?= $id ?>_hint" class="hint"><?= esc($hint) ?></p><?php endif; ?>
</div>
