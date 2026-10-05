<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
/** @var list<array<string,mixed>> $tree @var array<string,string> $types */
$fields = static function (string $action, array $row, string $uid, bool $isSub, int $categoryId = 0) use ($types): string {
    $v = static fn (string $k, $d = '') => esc((string) ($row[$k] ?? $d), 'attr');
    $sel = (array) ($row['listing_types'] ?? []);
    ob_start(); ?>
    <form action="<?= $action ?>" method="post" class="grid gap-4 rounded-2xl bg-surface-2 p-4 sm:grid-cols-2"><?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) ($row['id'] ?? 0) ?>"><?php if ($isSub): ?><input type="hidden" name="category_id" value="<?= $categoryId ?>"><?php endif; ?>
        <div><label class="label" for="n_<?= $uid ?>">Nombre</label><input id="n_<?= $uid ?>" name="name" class="input" maxlength="100" value="<?= $v('name') ?>" required></div>
        <div><label class="label" for="s_<?= $uid ?>">Slug (URL)</label><input id="s_<?= $uid ?>" name="slug" class="input" maxlength="80" pattern="[a-z0-9\-]+" value="<?= $v('slug') ?>" placeholder="se genera desde el nombre"></div>
        <div><label class="label" for="i_<?= $uid ?>">Ícono (Font Awesome)</label><input id="i_<?= $uid ?>" name="icon" class="input" maxlength="60" value="<?= $v('icon') ?>" placeholder="Ej: fa-solid fa-camera"></div>
        <div><label class="label" for="d_<?= $uid ?>">Descripción</label><input id="d_<?= $uid ?>" name="description" class="input" maxlength="255" value="<?= $v('description') ?>"></div>
        <div><label class="label" for="st_<?= $uid ?>">Título SEO</label><input id="st_<?= $uid ?>" name="seo_title" class="input" maxlength="160" value="<?= $v('seo_title') ?>"></div>
        <div><label class="label" for="sd_<?= $uid ?>">Descripción SEO</label><input id="sd_<?= $uid ?>" name="seo_description" class="input" maxlength="300" value="<?= $v('seo_description') ?>"></div>
        <fieldset class="sm:col-span-2"><legend class="label">Tipos de publicación admitidos <span class="font-normal text-muted">(ninguno = todos)</span></legend>
            <div class="flex flex-wrap gap-2"><?php foreach ($types as $code => $label): ?><label class="chip cursor-pointer has-[:checked]:!border-brand has-[:checked]:!bg-brand-soft has-[:checked]:font-bold"><input type="checkbox" class="sr-only" name="listing_types[]" value="<?= $code ?>" <?= in_array($code, $sel, true) ? 'checked' : '' ?>><?= esc($label) ?></label><?php endforeach; ?></div></fieldset>
        <div class="flex flex-wrap items-center gap-5 sm:col-span-2">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4 accent-brand" <?= ! isset($row['is_active']) || $row['is_active'] ? 'checked' : '' ?>> Activa</label>
            <?php if (! $isSub): ?><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show_in_home" value="1" class="size-4 accent-brand" <?= ! isset($row['show_in_home']) || $row['show_in_home'] ? 'checked' : '' ?>> Mostrar en la portada</label><?php endif; ?>
            <button class="btn-primary btn-sm ml-auto">Guardar</button>
        </div>
    </form>
    <?php return (string) ob_get_clean();
};
$moveBtns = static function (string $base, int $id, array $row, bool $first, bool $last): string {
    $btn = static fn (string $action, string $icon, string $label, bool $disabled = false): string => '<form action="' . $base . '/' . $id . '/' . $action . '" method="post" class="inline">' . csrf_field()
        . '<button class="btn-icon" aria-label="' . $label . '" title="' . $label . '"' . ($disabled ? ' disabled' : '') . '>' . icon($icon) . '</button></form>';

    return $btn('subir', 'arrow-up', 'Subir', $first) . $btn('bajar', 'arrow-down', 'Bajar', $last) . ($row['is_active'] ? $btn('desactivar', 'eye-slash', 'Desactivar') : $btn('activar', 'eye', 'Activar'));
};
?>
<?= component('page_header', ['title' => 'Categorías', 'subtitle' => 'Define cómo se organiza el catálogo. Los cambios se reflejan de inmediato en el sitio, el buscador y el SEO.',
    'actions' => '<button type="button" class="btn-primary" @click="$dispatch(\'new-category\')">' . icon('plus') . 'Nueva categoría</button>']) ?>

<div x-data="{ show: false }" @new-category.window="show = !show" class="mb-6" x-cloak x-show="show" x-transition>
    <div class="card p-5"><h2 class="mb-3 text-base font-bold">Nueva categoría</h2><?= $fields(site_url('admin/categorias'), [], 'new', false) ?></div>
</div>

<div class="space-y-5">
    <?php foreach ($tree as $i => $cat): $subs = $cat['subs']; ?>
        <article class="card p-5" x-data="{ edit: false, open: false, addSub: false }">
            <div class="flex flex-wrap items-center gap-3">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-xl <?= $cat['is_active'] ? 'bg-brand-soft text-brand-ink' : 'bg-surface-2 text-muted' ?>"><?= icon($cat['icon']) ?></span>
                <div class="min-w-0 flex-1"><h2 class="truncate font-bold"><?= esc($cat['name']) ?> <?php if (! $cat['is_active']): ?><span class="badge-neutral ml-1">Inactiva</span><?php endif; ?><?php if (! $cat['show_in_home']): ?><span class="badge-neutral ml-1">Oculta en portada</span><?php endif; ?></h2>
                    <p class="truncate text-xs text-muted">/<?= esc($cat['slug']) ?> · <?= number_es($counts[$cat['id']] ?? 0) ?> publicaciones · <?= count($subs) ?> subcategorías · <?= $cat['listing_types'] ? esc(implode(', ', array_map(static fn ($t) => $types[$t] ?? $t, $cat['listing_types']))) : 'todos los tipos' ?></p></div>
                <div class="flex items-center gap-1"><?= $moveBtns(site_url('admin/categorias'), (int) $cat['id'], $cat, $i === 0, $i === count($tree) - 1) ?>
                    <button type="button" class="btn-icon" @click="edit = !edit; open = true" aria-label="Editar categoría"><?= icon('pen') ?></button>
                    <button type="button" class="btn-icon" @click="open = !open" :aria-expanded="open" aria-label="Ver subcategorías"><i class="fa-solid fa-chevron-down transition-transform" :class="open ? 'rotate-180' : ''" aria-hidden="true"></i></button></div>
            </div>
            <div class="mt-4" x-cloak x-show="edit" x-transition><?= $fields(site_url('admin/categorias'), $cat, 'c' . $cat['id'], false) ?></div>

            <div class="mt-4 border-t border-line pt-4" x-cloak x-show="open" x-transition>
                <?php if ($subs === []): ?><p class="text-sm text-muted">Sin subcategorías.</p><?php endif; ?>
                <ul class="divide-y divide-line">
                    <?php foreach ($subs as $j => $s): ?>
                        <li class="py-2.5" x-data="{ editSub: false }">
                            <div class="flex flex-wrap items-center gap-3 text-sm"><span class="w-5 text-center text-muted"><?= $s['icon'] ? icon($s['icon']) : '' ?></span>
                                <span class="min-w-0 flex-1"><span class="font-semibold <?= $s['is_active'] ? '' : 'text-muted line-through' ?>"><?= esc($s['name']) ?></span> <span class="text-xs text-muted">/<?= esc($cat['slug']) ?>/<?= esc($s['slug']) ?> · <?= number_es($subCounts[$s['id']] ?? 0) ?></span></span>
                                <span class="flex items-center gap-1"><?= $moveBtns(site_url('admin/subcategorias'), (int) $s['id'], $s, $j === 0, $j === count($subs) - 1) ?><button type="button" class="btn-icon" @click="editSub = !editSub" aria-label="Editar subcategoría"><?= icon('pen') ?></button></span></div>
                            <div class="mt-3" x-cloak x-show="editSub" x-transition><?= $fields(site_url('admin/subcategorias'), $s, 's' . $s['id'], true, (int) $cat['id']) ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <button type="button" class="btn-ghost btn-sm mt-3" @click="addSub = !addSub"><?= icon('plus') ?>Agregar subcategoría</button>
                <div class="mt-3" x-cloak x-show="addSub" x-transition><?= $fields(site_url('admin/subcategorias'), [], 'ns' . $cat['id'], true, (int) $cat['id']) ?></div>
            </div>
        </article>
    <?php endforeach; ?>
</div>
<?= $this->endSection() ?>
