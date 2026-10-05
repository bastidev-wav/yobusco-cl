<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
/** @var \App\Entities\User $user @var array<string,mixed> $profile @var array<string,mixed>|null $public @var list<array<string,mixed>> $consents */
$pr = static fn (string $k, $d = 0) => (bool) ($profile[$k] ?? $d);
$mode = $profile['display_name_mode'] ?? 'full';
$consentLabels = ['terms' => 'Términos y condiciones', 'privacy' => 'Política de privacidad', 'cookies_analytics' => 'Cookies de analítica', 'cookies_marketing' => 'Cookies de marketing', 'marketing' => 'Comunicaciones comerciales', 'cookies' => 'Cookies'];
$pending = $user->status === 'pending_deletion';
?>
<?= component('page_header', ['title' => 'Privacidad', 'subtitle' => 'Tú decides qué se muestra y qué datos conservamos.']) ?>

<div class="space-y-6">
    <section class="card p-6" aria-labelledby="publico">
        <h2 id="publico" class="text-base font-bold">Qué se ve en tu perfil público</h2>
        <p class="mb-5 text-sm text-muted">Tu RUT, tu dirección y tus documentos <strong>nunca</strong> se muestran. Tu correo y teléfono solo se muestran si lo activas.</p>
        <form action="<?= site_url('cuenta/privacidad') ?>" method="post" class="space-y-6" x-data="{ mode: '<?= esc($mode, 'js') ?>' }"><?= csrf_field() ?>
            <fieldset><legend class="label">Cómo se muestra tu nombre</legend>
                <div class="grid gap-3 sm:grid-cols-3">
                    <?php foreach (['full' => ['Nombre completo', $user->first_name . ' ' . $user->last_name], 'first_initial' => ['Nombre e inicial', $user->first_name . ' ' . mb_substr((string) $user->last_name, 0, 1) . '.'], 'alias' => ['Alias', 'Elige un alias']] as $v => [$t, $example]): ?>
                        <label class="choice cursor-pointer"><input type="radio" name="display_name_mode" value="<?= $v ?>" x-model="mode" class="sr-only"><span class="block text-sm font-bold"><?= $t ?></span><span class="block text-xs text-muted"><?= esc($example) ?></span></label>
                    <?php endforeach; ?>
                </div>
                <div class="mt-3" x-show="mode === 'alias'" x-cloak><label class="label" for="alias">Alias</label><input id="alias" name="alias" class="input" maxlength="60" value="<?= esc((string) ($profile['alias'] ?? ''), 'attr') ?>" placeholder="Ej: Maestro Pedro"></div>
            </fieldset>

            <fieldset class="space-y-2"><legend class="label">Información visible</legend>
                <?php foreach (['show_commune' => ['Mi comuna', 'Ayuda a que te encuentren cerca de ti.', 1], 'show_rating' => ['Mi calificación', 'Promedio y cantidad de reseñas.', 1], 'show_member_since' => ['Miembro desde', 'Fecha en que te uniste.', 1], 'show_phone' => ['Mi teléfono', 'Cualquier persona podría llamarte. Recomendamos mantenerlo oculto.', 0], 'show_email' => ['Mi correo', 'No recomendado: usa el chat de YoBusco.', 0]] as $k => [$t, $h, $def]): ?>
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4 hover:bg-surface-2"><input type="checkbox" name="<?= $k ?>" value="1" class="mt-1 size-4 accent-brand" <?= $pr($k, $def) ? 'checked' : '' ?>><span><span class="block text-sm font-semibold"><?= $t ?></span><span class="block text-xs text-muted"><?= $h ?></span></span></label>
                <?php endforeach; ?>
            </fieldset>
            <div class="flex items-center justify-between gap-3"><?php if ($public): ?><a class="text-sm font-semibold underline" href="<?= site_url('perfil/' . $public['uuid']) ?>" target="_blank" rel="noopener">Ver mi perfil público</a><?php else: ?><span></span><?php endif; ?><button class="btn-primary">Guardar</button></div>
        </form>
    </section>

    <section class="card p-6" aria-labelledby="datos">
        <h2 id="datos" class="text-base font-bold">Tus datos</h2>
        <p class="mt-1 text-sm text-muted">Puedes descargar una copia de la información asociada a tu cuenta (perfil, publicaciones, mensajes, cotizaciones, reseñas, pagos y consentimientos) en formato JSON. No incluye contraseñas ni datos de otras personas.</p>
        <a href="<?= site_url('cuenta/privacidad/exportar') ?>" class="btn-outline mt-4"><?= icon('download') ?>Descargar mis datos</a>
    </section>

    <section class="card p-6" aria-labelledby="consent">
        <h2 id="consent" class="text-base font-bold">Consentimientos registrados</h2>
        <p class="mb-3 text-sm text-muted">Guardamos la versión y la fecha de lo que aceptaste. Revisa nuestras <a class="font-semibold underline" href="<?= site_url('privacidad') ?>">políticas de privacidad</a> y <a class="font-semibold underline" href="<?= site_url('cookies') ?>">cookies</a>.</p>
        <?php if ($consents === []): ?><p class="rounded-xl bg-surface-2 p-4 text-sm text-muted">Aún no hay consentimientos registrados.</p><?php else: ?>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table"><thead><tr><th>Fecha</th><th>Tipo</th><th>Versión</th><th>Decisión</th></tr></thead>
                <tbody><?php foreach ($consents as $c): ?><tr><td class="whitespace-nowrap"><?= esc(date_es($c['created_at'])) ?></td><td><?= esc($consentLabels[$c['consent_type']] ?? $c['consent_type']) ?></td><td><?= esc($c['version']) ?></td><td><span class="<?= $c['granted'] ? 'badge-success' : 'badge-neutral' ?>"><?= $c['granted'] ? 'Aceptado' : 'Retirado' ?></span></td></tr><?php endforeach; ?></tbody></table></div>
        <?php endif; ?>
    </section>

    <section class="card border-danger/40 p-6" aria-labelledby="eliminar">
        <h2 id="eliminar" class="text-base font-bold text-danger">Eliminar mi cuenta</h2>
        <?php if ($pending): ?>
            <p class="mt-2 text-sm">Tu cuenta está programada para eliminarse. Mientras dure el período de gracia puedes cancelar.</p>
            <form action="<?= site_url('cuenta/privacidad/cancelar-eliminacion') ?>" method="post" class="mt-4"><?= csrf_field() ?><button class="btn-primary">Cancelar eliminación</button></form>
        <?php else: ?>
            <p class="mt-2 text-sm text-muted">Al eliminar tu cuenta se cierran tus publicaciones y se anonimizan tus datos personales. Por obligaciones legales podemos conservar registros de pagos y de seguridad. Tienes <strong>15 días</strong> para arrepentirte.</p>
            <form action="<?= site_url('cuenta/privacidad/eliminar-cuenta') ?>" method="post" class="mt-4 grid gap-4 sm:grid-cols-2" x-data="confirmForm('¿Seguro que quieres programar la eliminación de tu cuenta?')" @submit="submit($event)"><?= csrf_field() ?>
                <?php if ($user->hasPassword()): ?><div><label class="label" for="del_pass">Tu contraseña</label><input id="del_pass" type="password" name="password" class="input" autocomplete="current-password" required></div><?php endif; ?>
                <div><label class="label" for="del_confirm">Escribe ELIMINAR para confirmar</label><input id="del_confirm" name="confirm" class="input" autocomplete="off" required></div>
                <div class="sm:col-span-2 flex justify-end"><button class="btn-danger"><?= icon('trash') ?>Eliminar mi cuenta</button></div>
            </form>
        <?php endif; ?>
    </section>
</div>
<?= $this->endSection() ?>
