<?php
/**
 * Textarea con contador opcional. @var string $name @var string $label @var mixed $value @var int|null $max @var int|null $rows
 */
$id    = $id ?? 'f_' . preg_replace('/[^a-z0-9_]/i', '_', $name);
$value = array_key_exists('value', get_defined_vars()) ? $value : old($name);
$error = $error ?? field_error($name, $errors ?? null);
$max   = $max ?? 0;
?>
<div x-data="counter(<?= json_attr((string) $value) ?>, <?= (int) $max ?>)">
    <?php if (! empty($label)): ?><label for="<?= $id ?>" class="label"><?= esc($label) ?><?php if (! empty($required)): ?> <span class="text-danger" aria-hidden="true">*</span><?php endif; ?></label><?php endif; ?>
    <textarea id="<?= $id ?>" name="<?= esc($name, 'attr') ?>" rows="<?= (int) ($rows ?? 5) ?>" class="textarea <?= $error ? 'input-invalid' : '' ?>" x-model="value"
              <?= $max ? 'maxlength="' . (int) $max . '"' : '' ?> <?= ! empty($placeholder) ? 'placeholder="' . esc($placeholder, 'attr') . '"' : '' ?> <?= ! empty($required) ? 'required' : '' ?>
              <?= $error ? 'aria-invalid="true"' : '' ?>></textarea>
    <div class="mt-1 flex justify-between gap-3">
        <?php if ($error): ?><p class="field-error" role="alert"><?= esc($error) ?></p><?php elseif (! empty($hint)): ?><p class="hint"><?= esc($hint) ?></p><?php else: ?><span></span><?php endif; ?>
        <?php if ($max): ?><span class="hint tabular-nums" x-text="len + ' / ' + max"></span><?php endif; ?>
    </div>
</div>
