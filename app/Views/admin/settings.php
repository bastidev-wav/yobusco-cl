<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
$items = [];
foreach ($sections as $k => $label) { $items[] = ['label' => $label, 'url' => site_url('admin/configuracion') . '?seccion=' . $k, 'active' => $tab === $k]; }
$fields = array_filter($definitions, static fn (array $d): bool => $d['section'] === $tab);
$oldPost = (array) (session('_ci_old_input')['post']['settings'] ?? []);
?>
<?= component('page_header', ['title' => 'Configuración', 'subtitle' => 'Los cambios se aplican de inmediato y quedan auditados.']) ?>
<?= component('form_errors') ?>
<div class="mb-5"><?= component('tabs', ['items' => $items]) ?></div>

<form action="<?= site_url('admin/configuracion') ?>" method="post" class="card max-w-3xl space-y-6 p-6" novalidate><?= csrf_field() ?><input type="hidden" name="tab" value="<?= esc($tab, 'attr') ?>">
    <?php foreach ($fields as $key => $def): $id = 's_' . preg_replace('/\W/', '_', $key); $v = $oldPost[$key] ?? $values[$key]; $name = 'settings[' . $key . ']'; ?>
        <div>
            <?php if ($def['type'] === 'bool'): ?>
                <input type="hidden" name="<?= $name ?>" value="0">
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4 hover:bg-surface-2"><input id="<?= $id ?>" type="checkbox" name="<?= $name ?>" value="1" class="mt-1 size-4 accent-brand" <?= $v ? 'checked' : '' ?>><span><span class="block text-sm font-semibold"><?= esc($def['label']) ?></span><?php if (! empty($def['description'])): ?><span class="block text-xs text-muted"><?= esc($def['description']) ?></span><?php endif; ?></span></label>
            <?php else: ?>
                <label class="label" for="<?= $id ?>"><?= esc($def['label']) ?></label>
                <?php if ($def['type'] === 'text'): ?><textarea id="<?= $id ?>" name="<?= $name ?>" rows="3" maxlength="1000" class="textarea"><?= esc((string) $v) ?></textarea>
                <?php elseif ($def['type'] === 'json'): ?><textarea id="<?= $id ?>" name="<?= $name ?>" rows="6" class="textarea font-mono text-xs"><?= esc(is_string($v) ? $v : json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></textarea>
                <?php elseif ($def['type'] === 'color'): ?><div class="flex items-center gap-3" x-data="{ c: '<?= esc((string) $v, 'js') ?>' }"><input type="color" class="h-11 w-16 cursor-pointer rounded-lg border border-line bg-surface p-1" x-model="c" aria-label="Elegir color"><input id="<?= $id ?>" name="<?= $name ?>" class="input max-w-40 font-mono" x-model="c" maxlength="7" pattern="#[0-9a-fA-F]{6}"></div>
                <?php else: ?><input id="<?= $id ?>" name="<?= $name ?>" class="input" type="<?= $def['type'] === 'int' ? 'number' : ($def['type'] === 'email' ? 'email' : ($def['type'] === 'url' ? 'url' : 'text')) ?>" value="<?= esc((string) $v, 'attr') ?>" maxlength="255"><?php endif; ?>
                <?php if (! empty($def['description'])): ?><p class="hint"><?= esc($def['description']) ?></p><?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <div class="flex items-center justify-between gap-3 border-t border-line pt-5"><p class="text-xs text-muted"><?= icon('lock') ?> Las credenciales (correo, SMS, pagos, OAuth) se configuran en el archivo <code>.env</code>, nunca aquí.</p><button class="btn-primary"><?= icon('floppy-disk') ?>Guardar sección</button></div>
</form>
<?= $this->endSection() ?>
