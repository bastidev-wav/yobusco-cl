<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<?php service('seo')->set(['title' => 'Nueva contraseña']); ?>
<?php if (! $valid): ?>
    <div class="text-center">
        <span class="mx-auto mb-4 flex size-16 items-center justify-center rounded-full bg-danger-soft text-3xl text-danger"><?= icon('link-slash') ?></span>
        <h1 class="text-2xl font-extrabold">El enlace no es válido</h1>
        <p class="mt-2 text-muted">Puede haber vencido o ya fue utilizado. Solicita uno nuevo.</p>
        <a href="<?= site_url('recuperar') ?>" class="btn-primary mt-6">Solicitar nuevo enlace</a>
    </div>
<?php else: ?>
    <h1 class="text-3xl font-extrabold tracking-tight">Crea una nueva contraseña</h1>
    <p class="mt-2 text-muted">Al cambiarla cerraremos tus sesiones en otros dispositivos.</p>
    <form action="<?= site_url('recuperar/' . $token) ?>" method="post" class="mt-8 space-y-5" novalidate><?= csrf_field() ?>
        <?= component('form_errors') ?>
        <?= component('input', ['name' => 'password', 'label' => 'Nueva contraseña', 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'hint' => 'Mínimo ' . (int) platform()->passwordMinLength . ' caracteres, con letras y números.']) ?>
        <?= component('input', ['name' => 'password_repeat', 'label' => 'Repite la contraseña', 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>
        <button type="submit" class="btn-primary btn-lg w-full">Guardar contraseña</button>
    </form>
<?php endif; ?>
<?= $this->endSection() ?>
