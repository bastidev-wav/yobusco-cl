<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<?php service('seo')->set(['title' => 'Crear cuenta']); ?>
<h1 class="text-3xl font-extrabold tracking-tight">Crea tu cuenta gratis</h1>
<p class="mt-2 text-muted">Publica, busca y cotiza. ¿Ya tienes cuenta? <a class="font-bold text-brand-ink hover:underline" href="<?= site_url('ingresar') ?>">Ingresa</a></p>

<form action="<?= site_url('registro') ?>" method="post" class="mt-7 space-y-4" novalidate x-data="{ show: false }"><?= csrf_field() ?>
    <input type="hidden" name="volver" value="<?= esc($back, 'attr') ?>">
    <?= component('form_errors') ?>
    <div class="grid gap-4 sm:grid-cols-2">
        <?= component('input', ['name' => 'first_name', 'label' => 'Nombre', 'required' => true, 'autocomplete' => 'given-name']) ?>
        <?= component('input', ['name' => 'last_name', 'label' => 'Apellidos', 'required' => true, 'autocomplete' => 'family-name']) ?>
    </div>
    <?= component('input', ['name' => 'email', 'label' => 'Correo electrónico', 'type' => 'email', 'required' => true, 'autocomplete' => 'email', 'attrs' => 'inputmode="email"']) ?>
    <?= component('input', ['name' => 'phone', 'label' => 'Teléfono', 'type' => 'tel', 'required' => true, 'autocomplete' => 'tel', 'placeholder' => '+56 9 1234 5678', 'hint' => 'Lo usamos para verificar tu cuenta. No se muestra públicamente.', 'attrs' => 'inputmode="tel"']) ?>
    <div>
        <label for="f_password" class="label">Contraseña <span class="text-danger" aria-hidden="true">*</span></label>
        <div class="relative">
            <input id="f_password" name="password" :type="show ? 'text' : 'password'" class="input pr-12 <?= field_error('password') ? 'input-invalid' : '' ?>" required autocomplete="new-password" minlength="<?= (int) platform()->passwordMinLength ?>">
            <button type="button" class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-muted hover:text-fg" @click="show = !show" :aria-label="show ? 'Ocultar contraseña' : 'Mostrar contraseña'"><i :class="show ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye'" aria-hidden="true"></i></button>
        </div>
        <?php if ($e = field_error('password')): ?><p class="field-error" role="alert"><?= esc($e) ?></p><?php else: ?><p class="hint">Mínimo <?= (int) platform()->passwordMinLength ?> caracteres, con letras y números.</p><?php endif; ?>
    </div>
    <?= component('input', ['name' => 'password_repeat', 'label' => 'Repite la contraseña', 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>

    <div class="space-y-2.5 pt-1">
        <label class="flex items-start gap-2.5 text-sm"><input type="checkbox" name="accept_terms" value="1" class="mt-1" required <?= old('accept_terms') ? 'checked' : '' ?>><span>Acepto los <a class="font-semibold text-brand-ink underline" href="<?= site_url('terminos') ?>" target="_blank">términos y condiciones</a> y la <a class="font-semibold text-brand-ink underline" href="<?= site_url('privacidad') ?>" target="_blank">política de privacidad</a>.</span></label>
        <?php if ($e = field_error('accept_terms')): ?><p class="field-error"><?= esc($e) ?></p><?php endif; ?>
        <label class="flex items-start gap-2.5 text-sm text-muted"><input type="checkbox" name="marketing_opt_in" value="1" class="mt-1" <?= old('marketing_opt_in') ? 'checked' : '' ?>><span>Quiero recibir novedades y ofertas de YoBusco (opcional).</span></label>
    </div>

    <button type="submit" class="btn-primary btn-lg w-full">Crear cuenta</button>
</form>

<div class="my-6 flex items-center gap-3 text-xs text-muted"><span class="h-px flex-1 bg-line"></span>o regístrate con<span class="h-px flex-1 bg-line"></span></div>
<div class="grid gap-3 sm:grid-cols-2">
    <?php if ($google): ?><a href="<?= site_url('auth/google') ?>" class="btn-outline"><i class="fa-brands fa-google" aria-hidden="true"></i>Google</a>
    <?php else: ?><span class="btn-outline cursor-not-allowed opacity-50" title="Se activa al configurar las credenciales de Google en .env" aria-disabled="true"><i class="fa-brands fa-google" aria-hidden="true"></i>Google</span><?php endif; ?>
    <?php if ($facebook): ?><a href="<?= site_url('auth/facebook') ?>" class="btn-outline"><i class="fa-brands fa-facebook-f" aria-hidden="true"></i>Facebook</a>
    <?php else: ?><span class="btn-outline cursor-not-allowed opacity-50" title="Se activa al configurar las credenciales de Facebook en .env" aria-disabled="true"><i class="fa-brands fa-facebook-f" aria-hidden="true"></i>Facebook</span><?php endif; ?>
</div>
<?= $this->endSection() ?>
