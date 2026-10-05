<?php
/**
 * Select. @var string $name @var string $label @var array<string|int,string> $options @var mixed $value @var bool $required
 * @var string|null $placeholder (opción vacía) @var string|null $hint @var string|null $error @var string|null $attrs
 */
$id    = $id ?? 'f_' . preg_replace('/[^a-z0-9_]/i', '_', $name);
$value = array_key_exists('value', get_defined_vars()) ? $value : old($name);
$error = $error ?? field_error($name, $errors ?? null);
?>
<div>
    <?php if (! empty($label)): ?><label for="<?= $id ?>" class="label"><?= esc($label) ?><?php if (! empty($required)): ?> <span class="text-danger" aria-hidden="true">*</span><?php endif; ?></label><?php endif; ?>
    <select id="<?= $id ?>" name="<?= esc($name, 'attr') ?>" class="select <?= $error ? 'input-invalid' : '' ?>" <?= ! empty($required) ? 'required' : '' ?> <?= $attrs ?? '' ?>>
        <?php if (isset($placeholder)): ?><option value=""><?= esc($placeholder) ?></option><?php endif; ?>
        <?php foreach ($options as $k => $optLabel): ?>
            <option value="<?= esc((string) $k, 'attr') ?>" <?= selected($k, $value) ?>><?= esc($optLabel) ?></option>
        <?php endforeach; ?>
    </select>
    <?php if ($error): ?><p class="field-error" role="alert"><?= esc($error) ?></p><?php elseif (! empty($hint)): ?><p class="hint"><?= esc($hint) ?></p><?php endif; ?>
</div>
