<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
/** @var \App\Entities\User $user @var list<array<string,mixed>> $pending @var bool $phoneCode */
$latest = static function (string $type) use ($pending): ?array {
    foreach ($pending as $row) {
        if ($row['type'] === $type) {
            return $row;
        }
    }

    return null;
};
$statusBadge = ['pending' => ['En revisión', 'badge-warning'], 'verified' => ['Aprobada', 'badge-success'], 'rejected' => ['Rechazada', 'badge-danger'], 'expired' => ['Vencida', 'badge-neutral'], 'cancelled' => ['Cancelada', 'badge-neutral']];
?>
<?= component('page_header', ['title' => 'Verificaciones', 'subtitle' => 'Las insignias generan confianza y mejoran tu alcance. Cada verificación es opcional salvo el correo.']) ?>

<div class="grid gap-6 lg:grid-cols-2">
    <!-- Correo -->
    <section class="card p-6">
        <div class="flex items-start justify-between gap-3"><div class="flex min-w-0 items-center gap-3"><span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-surface-2 text-lg text-muted"><?= icon('envelope') ?></span><div class="min-w-0"><h2 class="font-bold">Correo electrónico</h2><p class="break-all text-sm text-muted"><?= esc($user->email) ?></p></div></div>
            <?= $user->isEmailVerified() ? '<span class="badge-success">Verificado</span>' : '<span class="badge-warning">Pendiente</span>' ?></div>
        <?php if (! $user->isEmailVerified()): ?>
            <p class="mt-4 text-sm text-muted">Necesitas verificar tu correo para publicar y escribir a otros usuarios.</p>
            <form action="<?= site_url('verificar-email/reenviar') ?>" method="post" class="mt-4"><?= csrf_field() ?><button class="btn-primary btn-sm">Reenviar enlace de verificación</button></form>
        <?php endif; ?>
    </section>

    <!-- Teléfono -->
    <section class="card p-6" x-data="{ edit: <?= $user->phone ? 'false' : 'true' ?> }">
        <div class="flex items-start justify-between gap-3"><div class="flex min-w-0 items-center gap-3"><span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-surface-2 text-lg text-muted"><?= icon('mobile-screen') ?></span><div class="min-w-0"><h2 class="font-bold">Teléfono</h2><p class="text-sm text-muted"><?= $user->phone ? esc($user->phone) : 'Sin teléfono registrado' ?></p></div></div>
            <?= $user->isPhoneVerified() ? '<span class="badge-success">Verificado</span>' : '<span class="badge-warning">Pendiente</span>' ?></div>
        <?php if (! $user->isPhoneVerified()): ?>
            <form action="<?= site_url('verificacion/telefono') ?>" method="post" class="mt-4 space-y-3"><?= csrf_field() ?>
                <div x-show="edit" x-cloak><label class="label" for="ph">Teléfono móvil chileno</label><input id="ph" name="phone" class="input" value="<?= esc((string) $user->phone, 'attr') ?>" placeholder="+56 9 1234 5678" inputmode="tel" autocomplete="tel"></div>
                <div class="flex flex-wrap gap-2"><button class="btn-outline btn-sm"><?= icon('message') ?><?= $phoneCode ? 'Reenviar código' : 'Enviar código por SMS' ?></button><button type="button" class="btn-ghost btn-sm" x-show="!edit" @click="edit = true">Cambiar número</button></div>
            </form>
            <?php if ($phoneCode): ?>
                <form action="<?= site_url('verificacion/telefono/confirmar') ?>" method="post" class="mt-4 flex gap-2 border-t border-line pt-4"><?= csrf_field() ?>
                    <label class="sr-only" for="code">Código</label><input id="code" name="code" class="input max-w-[11rem] text-center text-lg font-bold tracking-[0.4em]" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="000000" autocomplete="one-time-code" required>
                    <button class="btn-primary">Confirmar</button></form>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <!-- Identidad -->
    <?php $id = $latest('identity'); ?>
    <section class="card p-6">
        <div class="flex items-start justify-between gap-3"><div class="flex min-w-0 items-center gap-3"><span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-surface-2 text-lg text-muted"><?= icon('id-card') ?></span><div class="min-w-0"><h2 class="font-bold">Identidad</h2><p class="text-sm text-muted">Cédula de identidad revisada por nuestro equipo.</p></div></div>
            <?= $user->isIdentityVerified() ? '<span class="badge-success">Verificada</span>' : ($id && $id['status'] === 'pending' ? '<span class="badge-warning">En revisión</span>' : '') ?></div>
        <?php if ($user->isIdentityVerified()): ?><p class="mt-4 text-sm text-success"><?= icon('shield-check') ?> Tu perfil muestra la insignia de identidad verificada.</p>
        <?php elseif ($id && $id['status'] === 'pending'): ?><p class="mt-4 text-sm text-muted">Recibimos tu documento el <?= esc(date_es($id['created_at'])) ?>. Te avisaremos cuando lo revisemos.</p>
        <?php else: ?>
            <?php if ($id && $id['status'] === 'rejected'): ?><p class="mt-4 rounded-xl bg-danger-soft p-3 text-sm text-danger"><strong>Tu última solicitud fue rechazada.</strong> <?= esc((string) $id['notes']) ?> Puedes intentarlo de nuevo con una foto más clara.</p><?php endif; ?>
            <?php if (! $user->hasRut()): ?><p class="mt-4 rounded-xl bg-surface-2 p-3 text-sm">Primero agrega tu RUT en <a class="font-bold underline" href="<?= site_url('cuenta/seguridad') ?>">Seguridad</a>.</p>
            <?php else: ?>
                <form action="<?= site_url('verificacion/documento') ?>" method="post" enctype="multipart/form-data" class="mt-4 space-y-3"><?= csrf_field() ?><input type="hidden" name="type" value="identity">
                    <div><label class="label" for="doc_id">Foto de tu cédula (anverso)</label><input id="doc_id" type="file" name="document" accept="image/jpeg,image/png,image/webp" class="input" required><p class="hint">Solo la ve el personal autorizado y se elimina tras la revisión.</p></div>
                    <div><label class="label" for="notes_id">Comentario (opcional)</label><input id="notes_id" name="notes" class="input" maxlength="500"></div>
                    <button class="btn-primary btn-sm">Solicitar verificación</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <!-- Empresa -->
    <?php $biz = $latest('business'); ?>
    <section class="card p-6">
        <div class="flex items-start justify-between gap-3"><div class="flex min-w-0 items-center gap-3"><span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-surface-2 text-lg text-muted"><?= icon('building-circle-check') ?></span><div class="min-w-0"><h2 class="font-bold">Empresa</h2><p class="text-sm text-muted">Documento que acredite tu empresa (SII, escritura, etc.).</p></div></div>
            <?= $user->isBusinessVerified() ? '<span class="badge-success">Verificada</span>' : ($biz && $biz['status'] === 'pending' ? '<span class="badge-warning">En revisión</span>' : '') ?></div>
        <?php if ($user->isBusinessVerified()): ?><p class="mt-4 text-sm text-success"><?= icon('shield-check') ?> Tu empresa muestra la insignia de verificada.</p>
        <?php elseif ($biz && $biz['status'] === 'pending'): ?><p class="mt-4 text-sm text-muted">Recibimos tu documento el <?= esc(date_es($biz['created_at'])) ?>. Lo revisaremos pronto.</p>
        <?php else: ?>
            <?php if ($biz && $biz['status'] === 'rejected'): ?><p class="mt-4 rounded-xl bg-danger-soft p-3 text-sm text-danger"><strong>Solicitud rechazada.</strong> <?= esc((string) $biz['notes']) ?></p><?php endif; ?>
            <form action="<?= site_url('verificacion/documento') ?>" method="post" enctype="multipart/form-data" class="mt-4 space-y-3"><?= csrf_field() ?><input type="hidden" name="type" value="business">
                <div><label class="label" for="doc_biz">Documento de la empresa (imagen)</label><input id="doc_biz" type="file" name="document" accept="image/jpeg,image/png,image/webp" class="input" required></div>
                <div><label class="label" for="notes_biz">Comentario (opcional)</label><input id="notes_biz" name="notes" class="input" maxlength="500"></div>
                <button class="btn-primary btn-sm">Solicitar verificación</button>
            </form>
        <?php endif; ?>
    </section>
</div>
<?= $this->endSection() ?>
