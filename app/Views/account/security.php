<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
/** @var \App\Entities\User $user @var bool $mfaEnabled @var bool $mfaRequired @var string|null $rutMasked @var bool $hasPassword @var list<array<string,mixed>> $logins */
$actionLabels = ['login' => ['Inicio de sesión', 'right-to-bracket', 'text-success'], 'login_locked' => ['Cuenta bloqueada por intentos fallidos', 'lock', 'text-danger'], 'password_changed' => ['Contraseña cambiada', 'key', 'text-info']];
?>
<?= component('page_header', ['title' => 'Seguridad', 'subtitle' => 'Protege el acceso a tu cuenta y tus datos sensibles.']) ?>
<?= component('form_errors') ?>

<div class="space-y-6">
    <section class="card p-6" aria-labelledby="pass">
        <h2 id="pass" class="text-base font-bold"><?= $hasPassword ? 'Cambiar contraseña' : 'Crear contraseña' ?></h2>
        <?php if (! $hasPassword): ?><p class="mt-1 text-sm text-muted">Tu cuenta usa inicio de sesión social. Puedes recuperar el acceso con el correo desde “¿Olvidaste tu contraseña?”.</p>
        <?php else: ?>
            <form action="<?= site_url('cuenta/seguridad/contrasena') ?>" method="post" class="mt-4 grid gap-4 sm:grid-cols-3" x-data="{ pw: '' }" novalidate><?= csrf_field() ?>
                <?= component('input', ['name' => 'current_password', 'label' => 'Contraseña actual', 'type' => 'password', 'value' => '', 'required' => true, 'autocomplete' => 'current-password']) ?>
                <div><label class="label" for="new_password">Nueva contraseña <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="new_password" name="new_password" type="password" class="input <?= field_error('new_password') ? 'input-invalid' : '' ?>" x-model="pw" autocomplete="new-password" minlength="10" required>
                    <?php if (field_error('new_password')): ?><p class="field-error" role="alert"><?= esc(field_error('new_password')) ?></p><?php endif; ?>
                    <p class="hint">Mínimo 10 caracteres, con letras y números. <span x-show="pw.length" x-cloak :class="pw.length >= 10 ? 'text-success' : 'text-warning'" x-text="pw.length + ' caracteres'"></span></p></div>
                <?= component('input', ['name' => 'new_password_repeat', 'label' => 'Repite la nueva contraseña', 'type' => 'password', 'value' => '', 'required' => true, 'autocomplete' => 'new-password']) ?>
                <div class="sm:col-span-3 flex items-center justify-between gap-3"><p class="text-xs text-muted"><?= icon('circle-info') ?> Al cambiarla cerraremos tus sesiones en otros dispositivos.</p><button class="btn-primary">Actualizar contraseña</button></div>
            </form>
        <?php endif; ?>
    </section>

    <section class="card p-6" aria-labelledby="dos-pasos">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div><h2 id="dos-pasos" class="text-base font-bold">Verificación en dos pasos</h2>
                <p class="mt-1 text-sm text-muted">Un código de tu teléfono además de la contraseña. Es la mejor defensa si alguien descubre tu clave.</p></div>
            <?= $mfaEnabled ? '<span class="badge-success">' . icon('circle-check') . 'Activa</span>' : ($mfaRequired ? '<span class="badge-warning">Obligatoria</span>' : '<span class="badge-neutral">Desactivada</span>') ?>
        </div>
        <a href="<?= site_url('cuenta/seguridad/2fa') ?>" class="btn-outline mt-4"><?= icon('shield-halved') ?><?= $mfaEnabled ? 'Administrar' : 'Activar' ?></a>
    </section>

    <section class="card p-6" aria-labelledby="mail">
        <h2 id="mail" class="text-base font-bold">Correo electrónico</h2>
        <p class="mt-1 text-sm text-muted">Correo actual: <strong class="text-fg"><?= esc($user->email) ?></strong> <?= $user->isEmailVerified() ? '<span class="badge-success ml-1">Verificado</span>' : '<span class="badge-warning ml-1">Sin verificar</span>' ?></p>
        <form action="<?= site_url('cuenta/seguridad/email') ?>" method="post" class="mt-4 grid gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end" novalidate><?= csrf_field() ?>
            <?= component('input', ['name' => 'new_email', 'label' => 'Nuevo correo', 'type' => 'email', 'value' => '', 'required' => true, 'autocomplete' => 'email']) ?>
            <?php if ($hasPassword): ?><?= component('input', ['name' => 'password', 'label' => 'Tu contraseña', 'type' => 'password', 'value' => '', 'required' => true, 'autocomplete' => 'current-password']) ?><?php else: ?><div></div><?php endif; ?>
            <button class="btn-outline">Enviar enlace</button>
        </form>
        <p class="mt-2 text-xs text-muted">Enviaremos un enlace de confirmación al nuevo correo. El cambio se aplica cuando lo abras.</p>
    </section>

    <section class="card p-6" aria-labelledby="rut">
        <h2 id="rut" class="text-base font-bold">RUT</h2>
        <p class="mt-1 text-sm text-muted"><?= icon('lock') ?> Se guarda cifrado y <strong>nunca</strong> se muestra en tu perfil ni en tus publicaciones. Solo lo usamos para validar tu identidad y evitar cuentas duplicadas.</p>
        <?php if ($rutMasked): ?>
            <p class="mt-4 inline-flex items-center gap-3 rounded-xl bg-surface-2 px-4 py-3 text-lg font-bold tracking-wide"><?= esc($rutMasked) ?><span class="badge-success">Guardado</span></p>
            <p class="mt-2 text-xs text-muted">Para modificarlo, contacta a soporte: es un dato sensible y su cambio se audita.</p>
        <?php else: ?>
            <form action="<?= site_url('cuenta/seguridad/rut') ?>" method="post" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-start" novalidate x-data="{ rut: '' }"><?= csrf_field() ?>
                <div class="flex-1"><label class="label sr-only" for="rut_input">RUT</label>
                    <input id="rut_input" name="rut" class="input <?= field_error('rut') ? 'input-invalid' : '' ?>" placeholder="12.345.678-5" x-model="rut" @input="rut = YB.formatRut(rut)" maxlength="12" autocomplete="off" required>
                    <?php if (field_error('rut')): ?><p class="field-error" role="alert"><?= esc(field_error('rut')) ?></p><?php endif; ?></div>
                <button class="btn-primary">Guardar RUT</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="card p-6" aria-labelledby="sessions">
        <h2 id="sessions" class="text-base font-bold">Sesiones y actividad reciente</h2>
        <p class="mt-1 text-sm text-muted"><?= $remembered > 0 ? 'Tienes ' . plural_es($remembered, 'dispositivo recordado', 'dispositivos recordados') . ' con “Mantener sesión iniciada”.' : 'No tienes dispositivos recordados.' ?> Cambiar tu contraseña los cierra todos.</p>
        <?php if ($logins === []): ?><p class="mt-4 rounded-xl bg-surface-2 p-4 text-sm text-muted">Sin actividad registrada todavía.</p><?php else: ?>
            <ul class="mt-4 divide-y divide-line text-sm">
                <?php foreach ($logins as $l): [$lbl, $ic, $tone] = $actionLabels[$l['action']] ?? [$l['action'], 'circle', 'text-muted']; ?>
                    <li class="flex items-center gap-3 py-3"><span class="<?= $tone ?>"><?= icon($ic) ?></span><span class="flex-1 font-semibold"><?= esc($lbl) ?></span><span class="text-xs text-muted"><?= esc((string) $l['ip']) ?> · <?= esc(time_ago($l['created_at'])) ?></span></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
<?= $this->endSection() ?>
