<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
/** @var array<string,mixed>|null $business */
$f   = static fn (string $k, $d = '') => old($k, $business[$k] ?? $d);
$soc = (array) ($business['social'] ?? []);
$byRegion = $allCommunes = [];
foreach ($communes as $c) {
    $allCommunes[(int) $c['id']] = $c;
}
$communeOptions = static function ($current) use ($communes): string {
    $html = '<option value="">Selecciona una comuna</option>';
    foreach ($communes as $c) {
        $html .= '<option value="' . (int) $c['id'] . '"' . ((string) $current === (string) $c['id'] ? ' selected' : '') . '>' . esc($c['name']) . '</option>';
    }

    return $html;
};
$capLabel = static fn (int $n): string => $n === -1 ? 'ilimitadas' : (string) $n;
$promoLabels = ['featured' => 'Destacada', 'promoted' => 'Promocionada', 'sponsored' => 'Patrocinada'];
$promoStatus = ['scheduled' => ['Programada', 'badge-info'], 'active' => ['Activa', 'badge-success'], 'ended' => ['Finalizada', 'badge-neutral'], 'cancelled' => ['Cancelada', 'badge-neutral']];
$publicUrl = $business ? site_url('empresas/' . $business['slug']) : null;
$logoUuid  = null;
if ($business && ! empty($business['logo_media_id'])) {
    $logoUuid = db_connect()->table('media_assets')->select('uuid')->where('id', $business['logo_media_id'])->get()->getRow('uuid');
}
?>
<?= component('page_header', ['title' => 'Panel de empresa', 'subtitle' => $business ? (string) $business['trade_name'] : 'Crea el perfil comercial de tu empresa o inmobiliaria.',
    'actions' => $publicUrl ? '<a href="' . $publicUrl . '" target="_blank" rel="noopener" class="btn-outline">' . icon('arrow-up-right-from-square') . 'Ver perfil público</a>' : '']) ?>
<?= component('form_errors') ?>

<?php if ($business === null && ! $canCreate): ?>
    <section class="card mx-auto max-w-2xl p-8 text-center">
        <span class="mx-auto mb-4 flex size-16 items-center justify-center rounded-2xl bg-brand-soft text-2xl text-brand-ink"><?= icon('building') ?></span>
        <h2 class="text-xl font-extrabold">El perfil de empresa está en el plan Empresa</h2>
        <p class="mx-auto mt-2 max-w-lg text-sm text-muted">Incluye página pública con tu marca, sucursales, equipo, campañas de visibilidad y estadísticas avanzadas.</p>
        <a href="<?= site_url('planes') ?>" class="btn-primary mt-6">Ver planes</a>
    </section>
<?php else: ?>
    <?php if ($business): ?>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <?= component('stat_card', ['label' => 'Publicaciones', 'value' => number_es($stats['listings']), 'icon' => 'tags', 'hint' => number_es($stats['views']) . ' visitas']) ?>
            <?= component('stat_card', ['label' => 'Contactos', 'value' => number_es($stats['contacts']), 'icon' => 'comments', 'hint' => $analytics >= 1 ? 'Conversión ' . number_es($stats['conversion'], 1) . '%' : 'Estadísticas básicas']) ?>
            <?= component('stat_card', ['label' => 'Cotizaciones enviadas', 'value' => number_es($stats['quotes_sent']), 'icon' => 'file-invoice-dollar', 'hint' => $stats['quotes_accepted'] . ' aceptadas']) ?>
            <?= component('stat_card', ['label' => 'Impresiones del perfil', 'value' => number_es((int) $business['impressions']), 'icon' => 'eye', 'hint' => (int) $business['leads_count'] . ' leads']) ?>
        </div>
    <?php endif; ?>

    <!-- Datos de la empresa -->
    <section class="card mt-8 p-6" aria-labelledby="emp">
        <h2 id="emp" class="mb-5 text-lg font-bold"><?= $business ? 'Datos de la empresa' : 'Crear perfil de empresa' ?></h2>
        <?php if ($business): ?>
            <form action="<?= site_url('cuenta/empresa/logo') ?>" method="post" enctype="multipart/form-data" class="mb-6 flex flex-col gap-4 rounded-2xl bg-surface-2 p-4 sm:flex-row sm:items-center"><?= csrf_field() ?>
                <?= component('avatar', ['uuid' => $logoUuid, 'name' => $business['trade_name'], 'size' => 'lg']) ?>
                <div class="flex-1"><label class="label" for="logo">Logo</label><input id="logo" type="file" name="logo" accept="image/jpeg,image/png,image/webp" class="input" required></div>
                <button class="btn-outline"><?= icon('upload') ?>Subir logo</button></form>
        <?php endif; ?>

        <form action="<?= site_url('cuenta/empresa') ?>" method="post" class="space-y-5" novalidate><?= csrf_field() ?>
            <div class="grid gap-4 sm:grid-cols-2">
                <?= component('input', ['name' => 'trade_name', 'label' => 'Nombre comercial', 'value' => $f('trade_name'), 'required' => true, 'attrs' => 'maxlength="160"']) ?>
                <?= component('input', ['name' => 'legal_name', 'label' => 'Razón social', 'value' => $f('legal_name'), 'attrs' => 'maxlength="190"']) ?>
                <div><label class="label" for="b_rut">RUT de la empresa</label>
                    <?php if ($rutMasked): ?><input id="b_rut" class="input" value="<?= esc($rutMasked, 'attr') ?>" disabled><p class="hint"><?= icon('lock') ?> Guardado cifrado y nunca público. Para cambiarlo, contacta a soporte.</p>
                    <?php else: ?><input id="b_rut" name="rut" class="input <?= field_error('rut') ? 'input-invalid' : '' ?>" placeholder="76.123.456-7" maxlength="12" x-data="{ v: '<?= esc(old('rut'), 'js') ?>' }" x-model="v" @input="v = YB.formatRut(v)" autocomplete="off"><?php if (field_error('rut')): ?><p class="field-error" role="alert"><?= esc(field_error('rut')) ?></p><?php else: ?><p class="hint">Se guarda cifrado y no se muestra públicamente.</p><?php endif; ?><?php endif; ?></div>
                <div><label class="label" for="b_commune">Comuna</label><select id="b_commune" name="commune_id" class="select"><?= $communeOptions($f('commune_id')) ?></select></div>
            </div>
            <?= component('textarea', ['name' => 'description', 'label' => 'Descripción', 'value' => $f('description'), 'max' => 3000, 'rows' => 5, 'hint' => 'Qué hace tu empresa y qué la distingue.']) ?>
            <div class="grid gap-4 sm:grid-cols-2">
                <?= component('input', ['name' => 'address_line', 'label' => 'Dirección comercial', 'value' => $f('address_line'), 'attrs' => 'maxlength="255"']) ?>
                <label class="flex cursor-pointer items-start gap-3 self-end rounded-xl border border-line p-3"><input type="checkbox" name="show_address" value="1" class="mt-1 size-4 accent-brand" <?= ! empty($business['show_address']) ? 'checked' : '' ?>><span class="text-sm"><span class="block font-semibold">Mostrar dirección en el perfil</span><span class="block text-xs text-muted">Útil para locales con atención al público.</span></span></label>
                <?= component('input', ['name' => 'phone', 'label' => 'Teléfono de contacto', 'value' => $f('phone'), 'attrs' => 'inputmode="tel"']) ?>
                <?= component('input', ['name' => 'email', 'label' => 'Correo de contacto', 'type' => 'email', 'value' => $f('email')]) ?>
                <?= component('input', ['name' => 'website', 'label' => 'Sitio web', 'type' => 'url', 'value' => $f('website'), 'placeholder' => 'https://']) ?>
            </div>
            <fieldset><legend class="label">Redes sociales</legend><div class="grid gap-3 sm:grid-cols-3"><?php foreach (['instagram' => 'Instagram', 'facebook' => 'Facebook', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'x' => 'X'] as $k => $t): ?>
                <div><label class="sr-only" for="bs_<?= $k ?>"><?= $t ?></label><input id="bs_<?= $k ?>" type="url" name="social[<?= $k ?>]" class="input" placeholder="<?= $t ?> (URL)" value="<?= esc((string) ($soc[$k] ?? ''), 'attr') ?>"></div><?php endforeach; ?></div></fieldset>
            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4"><input type="checkbox" name="is_real_estate" value="1" class="mt-1 size-4 accent-brand" <?= ! empty($business['is_real_estate']) ? 'checked' : '' ?>><span><span class="block text-sm font-semibold">Somos una inmobiliaria / corredora</span><span class="block text-xs text-muted">Activa herramientas y etiquetas para publicaciones de propiedades.</span></span></label>
            <div class="flex justify-end"><button class="btn-primary"><?= icon('floppy-disk') ?><?= $business ? 'Guardar cambios' : 'Crear perfil de empresa' ?></button></div>
        </form>
    </section>

    <?php if ($business): ?>
        <!-- Sucursales -->
        <section id="sucursales" class="card mt-8 p-6" x-data="{ form: false }" aria-labelledby="suc">
            <div class="mb-4 flex items-start justify-between gap-3"><div><h2 id="suc" class="text-lg font-bold">Sucursales</h2><p class="text-sm text-muted">Tu plan permite <?= $capLabel($maxBranches) ?> (<?= count($branches) ?> en uso).</p></div>
                <?php if ($maxBranches !== 0): ?><button type="button" class="btn-outline btn-sm" @click="form = !form"><?= icon('plus') ?>Agregar</button><?php endif; ?></div>
            <?php if ($maxBranches === 0): ?><p class="rounded-xl bg-surface-2 p-4 text-sm text-muted"><?= icon('lock') ?> Tu plan no incluye sucursales. <a class="font-bold underline" href="<?= site_url('planes') ?>">Mejorar plan</a></p><?php endif; ?>
            <?php if ($branches !== []): ?><ul class="mb-4 divide-y divide-line">
                <?php foreach ($branches as $b): ?><li class="flex items-center gap-3 py-3 text-sm"><span class="flex size-9 items-center justify-center rounded-lg bg-surface-2 text-muted"><?= icon('location-dot') ?></span>
                    <div class="min-w-0 flex-1"><p class="font-semibold"><?= esc($b['name']) ?><?php if ($b['is_main']): ?> <span class="badge-brand ml-1">Principal</span><?php endif; ?></p><p class="truncate text-xs text-muted"><?= esc(trim((string) $b['address_line'] . ' ' . ($b['commune_name'] ? '· ' . $b['commune_name'] : ''))) ?></p></div>
                    <form action="<?= site_url('cuenta/empresa/sucursales/' . (int) $b['id'] . '/eliminar') ?>" method="post" x-data="confirmForm('¿Eliminar esta sucursal?')" @submit="submit($event)"><?= csrf_field() ?><button class="btn-icon !text-danger" aria-label="Eliminar sucursal"><?= icon('trash') ?></button></form></li><?php endforeach; ?></ul><?php endif; ?>
            <form x-cloak x-show="form" x-transition action="<?= site_url('cuenta/empresa/sucursales') ?>" method="post" class="grid gap-4 rounded-2xl bg-surface-2 p-4 sm:grid-cols-2"><?= csrf_field() ?>
                <div><label class="label" for="br_name">Nombre de la sucursal</label><input id="br_name" name="name" class="input" maxlength="120" required></div>
                <div><label class="label" for="br_phone">Teléfono</label><input id="br_phone" name="phone" class="input" inputmode="tel"></div>
                <div><label class="label" for="br_addr">Dirección</label><input id="br_addr" name="address_line" class="input" maxlength="255"></div>
                <div><label class="label" for="br_com">Comuna</label><select id="br_com" name="commune_id" class="select"><?= $communeOptions('') ?></select></div>
                <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="is_main" value="1" class="size-4 accent-brand"> Es la sucursal principal</label>
                <div class="flex justify-end gap-2 sm:col-span-2"><button type="button" class="btn-ghost btn-sm" @click="form = false">Cancelar</button><button class="btn-primary btn-sm">Guardar sucursal</button></div>
            </form>
        </section>

        <!-- Equipo -->
        <section id="equipo" class="card mt-8 p-6" x-data="{ form: false }" aria-labelledby="eq">
            <div class="mb-4 flex items-start justify-between gap-3"><div><h2 id="eq" class="text-lg font-bold">Equipo</h2><p class="text-sm text-muted">Tu plan permite <?= $capLabel($maxTeam) ?> integrantes (<?= count($employees) ?> en uso).</p></div>
                <?php if ($maxTeam !== 0): ?><button type="button" class="btn-outline btn-sm" @click="form = !form"><?= icon('user-plus') ?>Agregar</button><?php endif; ?></div>
            <?php if ($maxTeam === 0): ?><p class="rounded-xl bg-surface-2 p-4 text-sm text-muted"><?= icon('lock') ?> Tu plan no incluye equipo. <a class="font-bold underline" href="<?= site_url('planes') ?>">Mejorar plan</a></p><?php endif; ?>
            <?php if ($employees !== []): ?><ul class="mb-4 divide-y divide-line">
                <?php foreach ($employees as $e): ?><li class="flex items-center gap-3 py-3 text-sm"><?= component('avatar', ['name' => $e['name'], 'size' => 'sm']) ?>
                    <div class="min-w-0 flex-1"><p class="font-semibold"><?= esc($e['name']) ?> <span class="<?= $e['status'] === 'active' ? 'badge-success' : 'badge-warning' ?> ml-1"><?= $e['status'] === 'active' ? 'Activo' : 'Invitado' ?></span></p><p class="truncate text-xs text-muted"><?= esc($e['email']) ?><?= $e['job_title'] ? ' · ' . esc($e['job_title']) : '' ?></p></div>
                    <form action="<?= site_url('cuenta/empresa/equipo/' . (int) $e['id'] . '/eliminar') ?>" method="post" x-data="confirmForm('¿Quitar a esta persona del equipo?')" @submit="submit($event)"><?= csrf_field() ?><button class="btn-icon !text-danger" aria-label="Quitar del equipo"><?= icon('user-minus') ?></button></form></li><?php endforeach; ?></ul><?php endif; ?>
            <form x-cloak x-show="form" x-transition action="<?= site_url('cuenta/empresa/equipo') ?>" method="post" class="grid gap-4 rounded-2xl bg-surface-2 p-4 sm:grid-cols-3"><?= csrf_field() ?>
                <div><label class="label" for="em_name">Nombre</label><input id="em_name" name="name" class="input" maxlength="120" required></div>
                <div><label class="label" for="em_mail">Correo</label><input id="em_mail" name="email" type="email" class="input" required></div>
                <div><label class="label" for="em_job">Cargo</label><input id="em_job" name="job_title" class="input" maxlength="120"></div>
                <div class="flex justify-end gap-2 sm:col-span-3"><button type="button" class="btn-ghost btn-sm" @click="form = false">Cancelar</button><button class="btn-primary btn-sm">Agregar integrante</button></div>
            </form>
        </section>

        <!-- Campañas y oportunidades -->
        <div class="mt-8 grid gap-6 xl:grid-cols-2">
            <section class="card p-6" aria-labelledby="camp">
                <h2 id="camp" class="mb-3 text-lg font-bold">Campañas de visibilidad</h2>
                <?php if (! $canCampaigns): ?><p class="rounded-xl bg-surface-2 p-4 text-sm text-muted"><?= icon('lock') ?> Las campañas están disponibles desde el plan PRO. <a class="font-bold underline" href="<?= site_url('planes') ?>">Ver planes</a></p><?php endif; ?>
                <?php if ($promotions === []): ?><p class="text-sm text-muted">Aún no tienes promociones. Destaca una publicación desde <a class="font-semibold underline" href="<?= site_url('cuenta/publicaciones') ?>">Mis publicaciones</a>.</p>
                <?php else: ?><ul class="divide-y divide-line text-sm"><?php foreach ($promotions as $p): [$pl, $pc] = $promoStatus[$p['status']] ?? [$p['status'], 'badge-neutral']; ?>
                    <li class="flex items-center justify-between gap-3 py-3"><div class="min-w-0"><p class="truncate font-semibold"><?= esc($p['title']) ?></p><p class="text-xs text-muted"><?= esc($promoLabels[$p['kind']] ?? $p['kind']) ?> · hasta <?= esc(date_es($p['ends_at'])) ?></p></div><span class="<?= $pc ?>"><?= esc($pl) ?></span></li><?php endforeach; ?></ul><?php endif; ?>
            </section>

            <section class="card p-6" aria-labelledby="bleads">
                <h2 id="bleads" class="mb-3 text-lg font-bold">Solicitudes que coinciden</h2>
                <?php if ($leads === []): ?><p class="text-sm text-muted">Cuando alguien publique una solicitud compatible con tus ofertas, aparecerá aquí.</p>
                <?php else: ?><ul class="divide-y divide-line text-sm"><?php foreach ($leads as $m): $l = $m['listing']; ?>
                    <li class="flex items-center justify-between gap-3 py-3"><div class="min-w-0"><p class="truncate font-semibold"><a class="hover:text-brand-ink" href="<?= esc($l->url(), 'attr') ?>"><?= esc((string) $l->title) ?></a></p><p class="text-xs text-muted"><?= (int) round($m['score']) ?>% de coincidencia · <?= esc($l->raw('commune_name')) ?></p></div><a href="<?= site_url('solicitudes/' . $l->id . '/cotizar') ?>" class="btn-outline btn-sm shrink-0">Cotizar</a></li><?php endforeach; ?></ul><?php endif; ?>
            </section>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?= $this->endSection() ?>
