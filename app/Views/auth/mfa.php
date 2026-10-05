<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<?php service('seo')->set(['title' => 'Verificación en dos pasos', 'noindex' => true]); ?>
<span class="mb-4 flex size-14 items-center justify-center rounded-2xl bg-brand-soft text-2xl text-brand-ink"><?= icon('shield-halved') ?></span>
<h1 class="text-3xl font-extrabold tracking-tight">Verificación en dos pasos</h1>
<p class="mt-2 text-muted">Abre tu app autenticadora e ingresa el código de 6 dígitos de YoBusco.</p>

<form action="<?= site_url('ingresar/verificacion') ?>" method="post" class="mt-8 space-y-5" novalidate x-data="{ recovery: false }"><?= csrf_field() ?>
    <?= component('form_errors') ?>
    <div>
        <label for="code" class="label" x-text="recovery ? 'Código de recuperación' : 'Código de 6 dígitos'">Código de 6 dígitos</label>
        <input id="code" name="code" x-ref="code" class="input text-center text-xl tracking-[0.3em]" :class="recovery ? '!tracking-widest !text-base' : ''" required autofocus autocomplete="one-time-code"
               :inputmode="recovery ? 'text' : 'numeric'" :maxlength="recovery ? 11 : 7" :placeholder="recovery ? 'xxxxx-xxxxx' : '000000'">
        <p class="hint" x-show="!recovery">El código cambia cada 30 segundos.</p>
        <p class="hint" x-cloak x-show="recovery">Cada código de recuperación sirve una sola vez.</p>
    </div>
    <button type="submit" class="btn-primary btn-lg w-full">Verificar y entrar</button>
    <div class="flex items-center justify-between text-sm">
        <button type="button" class="font-semibold text-brand-ink hover:underline" @click="recovery = !recovery; $nextTick(() => $refs.code?.focus())" x-text="recovery ? 'Usar mi app autenticadora' : 'Usar un código de recuperación'">Usar un código de recuperación</button>
    </div>
</form>
<form action="<?= site_url('ingresar/verificacion/cancelar') ?>" method="post" class="mt-6 border-t border-line pt-4 text-center text-sm"><?= csrf_field() ?>
    <button class="text-muted hover:text-fg hover:underline">Cancelar e iniciar sesión con otra cuenta</button>
</form>
<?= $this->endSection() ?>
