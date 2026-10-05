<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<?php service('seo')->set(['title' => 'Recuperar contraseña']); ?>
<h1 class="text-3xl font-extrabold tracking-tight">Recupera tu contraseña</h1>
<p class="mt-2 text-muted">Ingresa tu correo y te enviaremos un enlace para crear una nueva contraseña.</p>
<form action="<?= site_url('recuperar') ?>" method="post" class="mt-8 space-y-5" novalidate><?= csrf_field() ?>
    <?= component('form_errors') ?>
    <?= component('input', ['name' => 'email', 'label' => 'Correo electrónico', 'type' => 'email', 'required' => true, 'autocomplete' => 'email', 'attrs' => 'autofocus inputmode="email"']) ?>
    <button type="submit" class="btn-primary btn-lg w-full">Enviar enlace</button>
    <a href="<?= site_url('ingresar') ?>" class="btn-ghost w-full"><?= icon('arrow-left') ?>Volver a ingresar</a>
</form>
<?= $this->endSection() ?>
