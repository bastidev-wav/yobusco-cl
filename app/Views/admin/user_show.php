<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
/** @var \App\Entities\User $target */
$statusBadge = ['active' => ['Activo', 'badge-success'], 'suspended' => ['Suspendido', 'badge-warning'], 'banned' => ['Bloqueado', 'badge-danger'], 'pending_deletion' => ['Eliminación pendiente', 'badge-warning'], 'deleted' => ['Eliminado', 'badge-neutral']];
[$sl, $sc] = $statusBadge[$target->status] ?? [$target->status, 'badge-neutral'];
$can = static fn (string $p): bool => service('auth')->can($p);
$isSelf = $target->id === current_user()->id;
?>
<?= component('page_header', ['title' => $target->fullName(), 'subtitle' => '#' . $target->id . ' · ' . $target->email, 'breadcrumb' => [['label' => 'Usuarios', 'url' => site_url('admin/usuarios')], ['label' => 'Detalle']],
    'actions' => '<a class="btn-outline" target="_blank" rel="noopener" href="' . site_url('perfil/' . $target->uuid) . '">' . icon('arrow-up-right-from-square') . 'Perfil público</a>']) ?>

<div class="grid gap-6 xl:grid-cols-3">
    <div class="space-y-6 xl:col-span-2">
        <section class="card p-6" aria-labelledby="resumen">
            <div class="flex flex-wrap items-center gap-2"><h2 id="resumen" class="sr-only">Resumen</h2><span class="<?= $sc ?>"><?= $sl ?></span><span class="badge-neutral"><?= esc(\App\Enums\RoleCode::tryFrom($target->roleCode())?->label() ?? $target->roleCode()) ?></span><span class="badge-brand">Plan <?= esc($plan->name) ?></span>
                <?= component('verified_badges', ['badges' => ['email' => $target->isEmailVerified(), 'phone' => $target->isPhoneVerified(), 'identity' => $target->isIdentityVerified(), 'business' => $target->isBusinessVerified()]]) ?></div>
            <?php if ($target->suspended_reason): ?><p class="mt-3 rounded-xl bg-warning-soft p-3 text-sm text-warning"><strong>Motivo:</strong> <?= esc($target->suspended_reason) ?></p><?php endif; ?>
            <dl class="mt-5 grid grid-cols-2 gap-x-6 gap-y-4 text-sm sm:grid-cols-3">
                <?php foreach ([['Teléfono', $target->phone ?: '—'], ['Registro', date_es((string) $target->created_at, true)], ['Último acceso', $target->last_login_at ? date_es((string) $target->last_login_at, true) : '—'], ['Última IP', $target->last_login_ip ?: '—'],
                    ['Créditos', number_es($credits)], ['Suscripción', $subscription ? 'hasta ' . date_es((string) $subscription->current_period_end) : 'Sin suscripción'], ['Publicaciones', $counts['listings']], ['Cotizaciones enviadas', $counts['quotes']], ['Operaciones', $counts['deals']],
                    ['Reportes recibidos', $counts['reports_against']], ['Reportes enviados', $counts['reports_made']], ['Términos aceptados', $target->terms_accepted_at ? date_es((string) $target->terms_accepted_at) : '—']] as [$k, $v]): ?>
                    <div><dt class="text-xs text-muted"><?= $k ?></dt><dd class="font-semibold"><?= esc((string) $v) ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </section>

        <section class="card p-6" aria-labelledby="rutsec">
            <h2 id="rutsec" class="text-base font-bold">RUT (dato sensible)</h2>
            <p class="mt-1 text-sm text-muted">Está cifrado en la base de datos. Ver el RUT completo exige permiso especial y queda registrado en la auditoría.</p>
            <p class="mt-3 inline-flex items-center gap-3 rounded-xl bg-surface-2 px-4 py-3 text-lg font-bold tracking-wide"><?= esc($rutRevealed ?? $rutMasked ?? 'Sin RUT registrado') ?><?php if ($rutRevealed): ?><span class="badge-warning">Visible solo ahora</span><?php endif; ?></p>
            <?php if ($canSensitive && $rutMasked && ! $rutRevealed): ?>
                <form action="<?= site_url('admin/usuarios/' . $target->id . '/rut') ?>" method="post" class="mt-4 flex flex-col gap-3 sm:flex-row"><?= csrf_field() ?>
                    <label class="sr-only" for="rut_reason">Motivo</label><input id="rut_reason" name="reason" class="input" minlength="8" maxlength="200" placeholder="Motivo del acceso (se registra)" required>
                    <button class="btn-outline shrink-0"><?= icon('eye') ?>Ver RUT completo</button></form>
            <?php endif; ?>
        </section>

        <section class="card p-6" aria-labelledby="pubs">
            <h2 id="pubs" class="mb-3 text-base font-bold">Últimas publicaciones</h2>
            <?php if ($recentListings === []): ?><p class="text-sm text-muted">Sin publicaciones.</p><?php else: ?><ul class="divide-y divide-line text-sm"><?php foreach ($recentListings as $l): ?>
                <li class="flex items-center justify-between gap-3 py-2"><div class="min-w-0"><a class="block truncate font-semibold hover:text-brand-ink" href="<?= site_url('admin/publicaciones/' . (int) $l['id']) ?>"><?= esc($l['title'] ?: '(sin título)') ?></a><span class="text-xs text-muted"><?= esc($l['type']) ?> · <?= esc(time_ago($l['created_at'])) ?></span></div><?= component('listing_status', ['status' => $l['status']]) ?></li><?php endforeach; ?></ul><?php endif; ?>
        </section>

        <?php if ($can('logs.view')): ?>
        <section class="card p-6" aria-labelledby="aud">
            <h2 id="aud" class="mb-3 text-base font-bold">Auditoría relacionada</h2>
            <?php if ($audit === []): ?><p class="text-sm text-muted">Sin registros.</p><?php else: ?><ul class="divide-y divide-line text-sm"><?php foreach ($audit as $a): ?><li class="flex flex-wrap items-center justify-between gap-2 py-2"><span><span class="font-semibold"><?= esc($a['action']) ?></span> <span class="text-muted"><?= esc((string) $a['entity_type']) ?><?= $a['entity_id'] ? ' #' . (int) $a['entity_id'] : '' ?></span></span><span class="text-xs text-muted"><?= esc((string) $a['ip']) ?> · <?= esc(time_ago($a['created_at'])) ?></span></li><?php endforeach; ?></ul><?php endif; ?>
        </section>
        <?php endif; ?>
    </div>

    <div class="space-y-6">
        <?php if ($can('users.change_role') && ! $isSelf): ?>
        <section class="card p-5" aria-labelledby="rolesec">
            <h2 id="rolesec" class="mb-3 text-base font-bold">Rol</h2>
            <form action="<?= site_url('admin/usuarios/' . $target->id . '/rol') ?>" method="post" class="space-y-3"><?= csrf_field() ?>
                <label class="sr-only" for="role">Rol</label><select id="role" name="role" class="select"><?php foreach ($roles as $r): ?><option value="<?= esc($r['code'], 'attr') ?>" <?= selected($r['code'], $target->roleCode()) ?>><?= esc($r['name']) ?></option><?php endforeach; ?></select>
                <button class="btn-outline w-full">Cambiar rol</button><p class="text-xs text-muted">Solo puedes asignar roles inferiores al tuyo. El cambio se audita.</p>
            </form>
        </section>
        <?php endif; ?>

        <?php if ($can('users.suspend') && ! $isSelf): ?>
        <section class="card p-5" aria-labelledby="stsec" x-data="{ s: '<?= $target->status === 'active' ? 'suspended' : 'active' ?>' }">
            <h2 id="stsec" class="mb-3 text-base font-bold">Estado de la cuenta</h2>
            <form action="<?= site_url('admin/usuarios/' . $target->id . '/estado') ?>" method="post" class="space-y-3" x-data="confirmForm('¿Confirmas el cambio de estado de esta cuenta?')" @submit="submit($event)"><?= csrf_field() ?>
                <label class="sr-only" for="st">Estado</label><select id="st" name="status" class="select" x-model="s"><option value="active">Activa</option><option value="suspended">Suspendida (temporal)</option><option value="banned">Bloqueada (permanente)</option></select>
                <div x-show="s !== 'active'" x-cloak><label class="label" for="st_reason">Motivo (se informa al usuario)</label><textarea id="st_reason" name="reason" rows="3" maxlength="250" class="textarea"></textarea></div>
                <button class="btn-outline w-full">Aplicar</button><p class="text-xs text-muted">Al suspender se cierran sus sesiones y se pausan sus publicaciones.</p>
            </form>
        </section>
        <?php endif; ?>

        <?php if ($can('roles.assign_admin') && ! $isSelf && $mfaEnabled): ?>
        <section class="card p-5" aria-labelledby="mfasec">
            <h2 id="mfasec" class="mb-1 text-base font-bold">Verificación en dos pasos</h2>
            <p class="mb-3 text-sm text-muted">Activa. Si perdió su teléfono y sus códigos de recuperación, restablécela: tendrá que volver a configurarla.</p>
            <form action="<?= site_url('admin/usuarios/' . $target->id . '/mfa/restablecer') ?>" method="post" x-data="confirmForm('¿Restablecer la verificación en dos pasos de este usuario?')" @submit="submit($event)"><?= csrf_field() ?><button class="btn-outline w-full">Restablecer 2FA</button></form>
        </section>
        <?php endif; ?>

        <?php if ($can('credits.manage')): ?>
        <section class="card p-5" aria-labelledby="crsec">
            <h2 id="crsec" class="mb-3 text-base font-bold">Ajustar créditos</h2>
            <p class="mb-3 text-sm text-muted">Saldo actual: <strong class="text-fg"><?= number_es($credits) ?></strong></p>
            <form action="<?= site_url('admin/usuarios/' . $target->id . '/creditos') ?>" method="post" class="space-y-3"><?= csrf_field() ?>
                <div><label class="label" for="cr_amount">Créditos (+ suma / − resta)</label><input id="cr_amount" name="amount" type="number" class="input" step="1" min="-100000" max="100000" required></div>
                <div><label class="label" for="cr_reason">Motivo</label><input id="cr_reason" name="reason" class="input" maxlength="200" required></div>
                <button class="btn-outline w-full">Aplicar ajuste</button>
            </form>
        </section>
        <?php endif; ?>
    </div>
</div>
<?= $this->endSection() ?>
