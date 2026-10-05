<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<?php service('seo')->set(['title' => 'Ingresar']); ?>
<h1 class="text-3xl font-extrabold tracking-tight">Ingresa a tu cuenta</h1>
<p class="mt-2 text-muted">¿Nuevo en YoBusco? <a class="font-bold text-brand-ink hover:underline" href="<?= site_url('registro') ?>">Crea tu cuenta gratis</a></p>

<form action="<?= site_url('ingresar') ?>" method="post" class="mt-8 space-y-5" novalidate x-data="{ show: false }"><?= csrf_field() ?>
    <input type="hidden" name="volver" value="<?= esc($back, 'attr') ?>">
    <?= component('form_errors') ?>
    <?= component('input', ['name' => 'email', 'label' => 'Correo electrónico', 'type' => 'email', 'required' => true, 'autocomplete' => 'email', 'attrs' => 'autofocus inputmode="email"']) ?>
    <div>
        <div class="mb-1.5 flex items-center justify-between"><label for="f_password" class="label !mb-0">Contraseña <span class="text-danger" aria-hidden="true">*</span></label><a href="<?= site_url('recuperar') ?>" class="text-xs font-semibold text-brand-ink hover:underline">¿Olvidaste tu contraseña?</a></div>
        <div class="relative">
            <input id="f_password" name="password" :type="show ? 'text' : 'password'" class="input pr-12" required autocomplete="current-password">
            <button type="button" class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-muted hover:text-fg" @click="show = !show" :aria-label="show ? 'Ocultar contraseña' : 'Mostrar contraseña'"><i :class="show ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye'" aria-hidden="true"></i></button>
        </div>
    </div>
    <label class="flex items-center gap-2.5 text-sm"><input type="checkbox" name="remember" value="1">Mantener mi sesión iniciada en este dispositivo</label>
    <button type="submit" class="btn-primary btn-lg w-full">Ingresar</button>
</form>

<div class="my-6 flex items-center gap-3 text-xs text-muted"><span class="h-px flex-1 bg-line"></span>o continúa con<span class="h-px flex-1 bg-line"></span></div>
<div class="grid gap-3 sm:grid-cols-2">
    <?php if ($google): ?><a href="<?= site_url('auth/google') . ($back ? '?volver=' . rawurlencode($back) : '') ?>" class="btn-outline"><i class="fa-brands fa-google" aria-hidden="true"></i>Google</a>
    <?php else: ?><span class="btn-outline cursor-not-allowed opacity-50" title="Se activa al configurar las credenciales de Google en .env" aria-disabled="true"><i class="fa-brands fa-google" aria-hidden="true"></i>Google</span><?php endif; ?>
    <?php if ($facebook): ?><a href="<?= site_url('auth/facebook') . ($back ? '?volver=' . rawurlencode($back) : '') ?>" class="btn-outline"><i class="fa-brands fa-facebook-f" aria-hidden="true"></i>Facebook</a>
    <?php else: ?><span class="btn-outline cursor-not-allowed opacity-50" title="Se activa al configurar las credenciales de Facebook en .env" aria-disabled="true"><i class="fa-brands fa-facebook-f" aria-hidden="true"></i>Facebook</span><?php endif; ?>
</div>
<?php if (! $google || ! $facebook): ?><p class="mt-3 text-center text-xs text-muted">El acceso social se habilita al configurar las credenciales del proveedor.</p><?php endif; ?>
<?= $this->endSection() ?>
