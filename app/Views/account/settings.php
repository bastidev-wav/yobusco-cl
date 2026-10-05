<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
/** @var \App\Entities\User $user @var array<string,mixed> $profile @var list<array<string,mixed>> $communes @var array<int,array<string,mixed>> $regions */
$p = static fn (string $k, $d = '') => old($k, $profile[$k] ?? $d);
$byRegion = $allCommunes = [];
foreach ($communes as $c) {
    $allCommunes[(int) $c['id']] = $c;
    $byRegion[(int) $c['region_id']][] = $c;
}
$communeSelect = static function (string $name, $current, string $id) use ($byRegion, $regions): string {
    $html = '<select id="' . $id . '" name="' . $name . '" class="select"><option value="">Selecciona una comuna</option>';
    foreach ($regions as $rid => $r) {
        if (empty($byRegion[$rid])) {
            continue;
        }
        $html .= '<optgroup label="' . esc($r['name'], 'attr') . '">';
        foreach ($byRegion[$rid] as $c) {
            $html .= '<option value="' . (int) $c['id'] . '"' . ((string) $current === (string) $c['id'] ? ' selected' : '') . '>' . esc($c['name']) . '</option>';
        }
        $html .= '</optgroup>';
    }

    return $html . '</select>';
};
$pct = (int) $completion['percent'];
?>
<?= component('page_header', ['title' => 'Perfil y configuración', 'subtitle' => 'Mantén tus datos al día. Lo privado siempre se mantiene privado.']) ?>
<?= component('form_errors') ?>

<?php if ($completion['missing'] !== []): ?>
    <div class="card mb-6 p-5"><div class="flex items-center justify-between"><p class="text-sm font-bold">Tu perfil está al <?= $pct ?>%</p><span class="text-xs text-muted">Faltan <?= count($completion['missing']) ?> pasos</span></div>
        <div class="mt-2 h-2 overflow-hidden rounded-full bg-surface-2"><div class="h-full rounded-full bg-brand" x-data :style="{ width: '<?= $pct ?>%' }"></div></div></div>
<?php endif; ?>

<div class="space-y-6">
    <!-- Foto -->
    <section class="card p-6" aria-labelledby="foto">
        <h2 id="foto" class="mb-4 text-base font-bold">Foto de perfil</h2>
        <form action="<?= site_url('cuenta/configuracion/avatar') ?>" method="post" enctype="multipart/form-data" class="flex flex-col gap-4 sm:flex-row sm:items-center"><?= csrf_field() ?>
            <?= component('avatar', ['uuid' => $public['avatar_uuid'] ?? null, 'name' => $public['name'] ?? $user->fullName(), 'size' => 'xl']) ?>
            <div class="min-w-0 flex-1"><label for="avatar" class="label">Sube una imagen cuadrada (JPG, PNG o WebP)</label><input id="avatar" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" class="input" required>
                <p class="hint">Revisamos automáticamente las imágenes para proteger a la comunidad. Máx. 5 MB.</p></div>
            <button class="btn-primary"><?= icon('upload') ?>Subir foto</button>
        </form>
    </section>

    <!-- Datos básicos -->
    <section class="card p-6" aria-labelledby="datos">
        <h2 id="datos" class="mb-4 text-base font-bold">Datos personales</h2>
        <form action="<?= site_url('cuenta/configuracion/perfil') ?>" method="post" class="space-y-5" novalidate><?= csrf_field() ?>
            <div class="grid gap-4 sm:grid-cols-2">
                <?= component('input', ['name' => 'first_name', 'label' => 'Nombre', 'value' => old('first_name', $user->first_name), 'required' => true, 'autocomplete' => 'given-name']) ?>
                <?= component('input', ['name' => 'last_name', 'label' => 'Apellidos', 'value' => old('last_name', $user->last_name), 'required' => true, 'autocomplete' => 'family-name']) ?>
                <div><label class="label" for="email_ro">Correo</label><input id="email_ro" class="input" value="<?= esc($user->email, 'attr') ?>" disabled><p class="hint">Para cambiarlo ve a <a class="font-semibold underline" href="<?= site_url('cuenta/seguridad') ?>">Seguridad</a>.</p></div>
                <div><label class="label" for="phone_ro">Teléfono</label><input id="phone_ro" class="input" value="<?= esc((string) $user->phone, 'attr') ?>" disabled><p class="hint">Se gestiona en <a class="font-semibold underline" href="<?= site_url('cuenta/verificacion') ?>">Verificaciones</a>.</p></div>
                <div><label class="label" for="commune_id">Comuna</label><?= $communeSelect('commune_id', $p('commune_id'), 'commune_id') ?></div>
                <?= component('input', ['name' => 'birth_date', 'label' => 'Fecha de nacimiento', 'type' => 'date', 'value' => $p('birth_date'), 'attrs' => 'max="' . date('Y-m-d', strtotime('-18 years')) . '"', 'hint' => 'Opcional y privada. Debes ser mayor de 18 años.']) ?>
            </div>
            <?= component('textarea', ['name' => 'bio', 'label' => 'Sobre ti', 'value' => $p('bio'), 'max' => 600, 'rows' => 4, 'hint' => 'Se muestra en tu perfil público.']) ?>
            <?= component('input', ['name' => 'website', 'label' => 'Sitio web', 'type' => 'url', 'value' => $p('website'), 'placeholder' => 'https://', 'autocomplete' => 'url']) ?>
            <div class="flex justify-end"><button class="btn-primary"><?= icon('floppy-disk') ?>Guardar cambios</button></div>
        </form>
    </section>

    <!-- Direcciones privadas -->
    <section id="direcciones" class="card p-6" x-data="{ editing: null, form: false }" aria-labelledby="dirs">
        <div class="mb-4 flex items-start justify-between gap-3"><div><h2 id="dirs" class="text-base font-bold">Direcciones</h2><p class="text-sm text-muted"><?= icon('lock', 'text-xs') ?> Son privadas: nunca se muestran en tus publicaciones ni en tu perfil.</p></div>
            <button type="button" class="btn-outline btn-sm" @click="form = !form"><?= icon('plus') ?>Agregar</button></div>

        <?php if ($addresses === []): ?><p class="rounded-xl bg-surface-2 p-4 text-sm text-muted" x-show="!form">Aún no guardas direcciones.</p><?php endif; ?>
        <ul class="mb-4 space-y-2">
            <?php foreach ($addresses as $a): $comm = $a['commune_id'] ? ($allCommunes[(int) $a['commune_id']] ?? null) : null; ?>
                <li class="flex items-center gap-3 rounded-xl border border-line p-3 text-sm">
                    <span class="flex size-9 items-center justify-center rounded-lg bg-surface-2 text-muted"><?= icon('house') ?></span>
                    <div class="min-w-0 flex-1"><p class="font-semibold"><?= esc($a['label']) ?><?php if (! empty($a['is_default'])): ?> <span class="badge-brand ml-1">Principal</span><?php endif; ?></p>
                        <p class="truncate text-muted"><?= esc(trim($a['street'] . ' ' . ($a['number'] ?? '') . (! empty($a['apartment']) ? ', depto ' . $a['apartment'] : '') . ($comm ? ' · ' . $comm['name'] : ''))) ?></p></div>
                    <form action="<?= site_url('cuenta/configuracion/direcciones/' . (int) $a['id'] . '/eliminar') ?>" method="post" x-data="confirmForm('¿Eliminar esta dirección?')" @submit="submit($event)"><?= csrf_field() ?><button class="btn-icon !text-danger" aria-label="Eliminar dirección"><?= icon('trash') ?></button></form>
                </li>
            <?php endforeach; ?>
        </ul>

        <form x-cloak x-show="form" x-transition action="<?= site_url('cuenta/configuracion/direcciones') ?>" method="post" class="space-y-4 rounded-2xl bg-surface-2 p-4" novalidate><?= csrf_field() ?>
            <div class="grid gap-4 sm:grid-cols-4">
                <div class="sm:col-span-2"><label class="label" for="a_street">Calle</label><input id="a_street" name="street" class="input" maxlength="160" required autocomplete="address-line1"></div>
                <div><label class="label" for="a_number">Número</label><input id="a_number" name="number" class="input" maxlength="20"></div>
                <div><label class="label" for="a_apt">Depto / oficina</label><input id="a_apt" name="apartment" class="input" maxlength="20"></div>
                <div class="sm:col-span-2"><label class="label" for="a_commune">Comuna</label><?= $communeSelect('commune_id', '', 'a_commune') ?></div>
                <div><label class="label" for="a_postal">Código postal</label><input id="a_postal" name="postal_code" class="input" maxlength="12" autocomplete="postal-code"></div>
                <div><label class="label" for="a_label">Etiqueta</label><input id="a_label" name="label" class="input" maxlength="40" value="Casa"></div>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_default" value="1" class="size-4 accent-brand"> Usar como dirección principal</label>
            <div class="flex justify-end gap-2"><button type="button" class="btn-ghost" @click="form = false">Cancelar</button><button class="btn-primary">Guardar dirección</button></div>
        </form>
    </section>

    <!-- Comunicaciones -->
    <section id="comunicaciones" class="card p-6" aria-labelledby="comms">
        <h2 id="comms" class="mb-1 text-base font-bold">Comunicaciones por correo</h2>
        <p class="mb-4 text-sm text-muted">Los avisos importantes de seguridad y de tu cuenta siempre se envían.</p>
        <form action="<?= site_url('cuenta/configuracion/notificaciones') ?>" method="post" class="space-y-3"><?= csrf_field() ?>
            <?php foreach ([['notify_email_messages', 'Nuevos mensajes', 'Cuando alguien te escribe en el chat.'], ['notify_email_quotes', 'Cotizaciones', 'Cuando recibes o aceptan una cotización.'], ['notify_email_matches', 'Coincidencias', 'Solicitudes u ofertas que coinciden contigo.'], ['notify_email_marketing', 'Novedades y promociones', 'Consejos, novedades de YoBusco y ofertas. Puedes retirar tu consentimiento cuando quieras.']] as [$key, $title, $help]): ?>
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4 hover:bg-surface-2">
                    <input type="checkbox" name="<?= $key ?>" value="1" class="mt-1 size-4 accent-brand" <?= ! empty($profile[$key]) ? 'checked' : '' ?>>
                    <span><span class="block text-sm font-semibold"><?= esc($title) ?></span><span class="block text-xs text-muted"><?= esc($help) ?></span></span>
                </label>
            <?php endforeach; ?>
            <div class="flex justify-end pt-2"><button class="btn-primary">Guardar preferencias</button></div>
        </form>
    </section>
</div>
<?= $this->endSection() ?>
