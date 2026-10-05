<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
/**
 * Verificación en dos pasos.
 * @var \App\Entities\User $user @var bool $enabled @var bool $required @var bool $hasPassword
 * @var array{secret: string, uri: string, qr: string}|null $setup @var int $codesLeft @var list<string> $recovery
 */
?>
<?= component('page_header', ['title' => 'Verificación en dos pasos', 'subtitle' => 'Además de tu contraseña, te pediremos un código de tu teléfono al iniciar sesión.', 'actions' => '<a class="btn-outline" href="' . site_url('cuenta/seguridad') . '">' . icon('arrow-left') . 'Seguridad</a>']) ?>
<?= component('form_errors') ?>

<?php if ($required && ! $enabled): ?>
    <p class="mb-5 rounded-2xl bg-warning-soft p-4 text-sm text-warning"><?= icon('triangle-exclamation') ?> Tu rol tiene acceso al panel de administración, así que la verificación en dos pasos es <strong>obligatoria</strong>. Actívala para poder entrar.</p>
<?php endif; ?>

<div class="space-y-6">
    <?php if ($recovery !== []): ?>
        <section class="card border-brand p-6" aria-labelledby="codigos-nuevos" x-data="{ copied: false }">
            <h2 id="codigos-nuevos" class="text-base font-bold"><?= icon('key') ?> Tus códigos de recuperación</h2>
            <p class="mt-1 text-sm text-muted">Si pierdes tu teléfono, cada código te deja entrar <strong>una sola vez</strong>. <strong>Guárdalos ahora</strong> en un lugar seguro: no volveremos a mostrarlos.</p>
            <ul class="mt-4 grid gap-2 font-mono text-sm sm:grid-cols-2" id="recovery-list"><?php foreach ($recovery as $code): ?><li class="rounded-lg bg-surface-2 px-3 py-2 tracking-wider"><?= esc($code) ?></li><?php endforeach; ?></ul>
            <div class="mt-4 flex flex-wrap gap-2">
                <button type="button" class="btn-outline" data-codes="<?= esc(implode("\n", $recovery), 'attr') ?>" @click="navigator.clipboard.writeText($el.dataset.codes).then(() => { copied = true; setTimeout(() => copied = false, 1500) })"><?= icon('copy') ?><span x-show="!copied">Copiar</span><span x-cloak x-show="copied">¡Copiado!</span></button>
                <button type="button" class="btn-outline" data-codes="<?= esc("Códigos de recuperación de YoBusco\n" . implode("\n", $recovery), 'attr') ?>" @click="const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([$el.dataset.codes], { type: 'text/plain' })); a.download = 'yobusco-codigos-recuperacion.txt'; a.click(); URL.revokeObjectURL(a.href)"><?= icon('download') ?>Descargar .txt</button>
            </div>
        </section>
    <?php endif; ?>

    <?php if (! $enabled && $setup !== null): ?>
        <section class="card p-6" aria-labelledby="activar">
            <h2 id="activar" class="text-base font-bold">Activar</h2>
            <ol class="mt-3 list-decimal space-y-1 pl-5 text-sm text-muted">
                <li>Instala una app autenticadora (Google Authenticator, Microsoft Authenticator, Authy, 1Password…).</li>
                <li>Escanea el código QR o ingresa la clave manualmente.</li>
                <li>Escribe el código de 6 dígitos que muestra la app.</li>
            </ol>
            <div class="mt-5 grid gap-6 sm:grid-cols-[auto_1fr] sm:items-start">
                <div class="mx-auto w-[220px] max-w-full rounded-2xl border border-line bg-white p-2 [&_svg]:block [&_svg]:h-auto [&_svg]:w-full" role="img" aria-label="Código QR para tu app autenticadora"><?= $setup['qr'] ?></div>
                <div class="space-y-4">
                    <div><p class="label">¿No puedes escanear? Clave manual</p><p class="select-all break-all rounded-lg bg-surface-2 px-3 py-2 font-mono text-sm tracking-wider"><?= esc(implode(' ', str_split($setup['secret'], 4))) ?></p></div>
                    <form action="<?= site_url('cuenta/seguridad/2fa/activar') ?>" method="post" class="space-y-3" novalidate><?= csrf_field() ?>
                        <div><label class="label" for="code">Código de 6 dígitos</label><input id="code" name="code" class="input max-w-48 text-center text-lg tracking-[0.3em]" inputmode="numeric" maxlength="7" autocomplete="one-time-code" placeholder="000000" required></div>
                        <button class="btn-primary"><?= icon('shield-halved') ?>Activar verificación</button>
                    </form>
                </div>
            </div>
        </section>
    <?php elseif ($enabled): ?>
        <section class="card p-6" aria-labelledby="estado">
            <div class="flex items-start justify-between gap-3"><div><h2 id="estado" class="text-base font-bold">Estado</h2><p class="mt-1 text-sm text-muted">Te pediremos un código cada vez que inicies sesión.</p></div><span class="badge-success"><?= icon('circle-check') ?>Activa</span></div>
            <p class="mt-3 text-sm">Códigos de recuperación disponibles: <strong class="<?= $codesLeft <= 2 ? 'text-danger' : '' ?>"><?= $codesLeft ?></strong><?php if ($codesLeft <= 2): ?> <span class="text-danger">· genera códigos nuevos pronto</span><?php endif; ?></p>
        </section>

        <section class="card p-6" aria-labelledby="regenerar">
            <h2 id="regenerar" class="text-base font-bold">Generar códigos de recuperación nuevos</h2>
            <p class="mt-1 text-sm text-muted">Los códigos anteriores dejarán de servir.</p>
            <form action="<?= site_url('cuenta/seguridad/2fa/codigos') ?>" method="post" class="mt-4 grid gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end" novalidate><?= csrf_field() ?>
                <?php if ($hasPassword): ?><?= component('input', ['name' => 'password', 'label' => 'Tu contraseña', 'type' => 'password', 'value' => '', 'required' => true, 'autocomplete' => 'current-password']) ?><?php else: ?><div></div><?php endif; ?>
                <?= component('input', ['name' => 'code', 'label' => 'Código de la app', 'value' => '', 'required' => true, 'autocomplete' => 'one-time-code', 'attrs' => 'inputmode="numeric" maxlength="7"']) ?>
                <button class="btn-outline">Generar</button>
            </form>
        </section>

        <section class="card p-6" aria-labelledby="desactivar">
            <h2 id="desactivar" class="text-base font-bold">Desactivar</h2>
            <?php if ($required): ?>
                <p class="mt-1 text-sm text-muted">Tu rol exige verificación en dos pasos, por eso no se puede desactivar.</p>
            <?php else: ?>
                <p class="mt-1 text-sm text-muted">Tu cuenta quedará protegida solo con la contraseña. Cerraremos las sesiones recordadas en otros dispositivos.</p>
                <form action="<?= site_url('cuenta/seguridad/2fa/desactivar') ?>" method="post" class="mt-4 grid gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end" novalidate x-data="confirmForm('¿Desactivar la verificación en dos pasos?')" @submit="submit($event)"><?= csrf_field() ?>
                    <?php if ($hasPassword): ?><?= component('input', ['name' => 'password', 'label' => 'Tu contraseña', 'type' => 'password', 'value' => '', 'required' => true, 'autocomplete' => 'current-password']) ?><?php else: ?><div></div><?php endif; ?>
                    <?= component('input', ['name' => 'code', 'label' => 'Código de la app', 'value' => '', 'required' => true, 'autocomplete' => 'one-time-code', 'attrs' => 'inputmode="numeric" maxlength="7"']) ?>
                    <button class="btn-danger">Desactivar</button>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
