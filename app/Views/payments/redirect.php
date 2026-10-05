<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
/**
 * Pasarela de envío por POST (Webpay Oneclick): el navegador envía este formulario solo y el cliente sigue en el sitio de
 * Transbank. Sin JavaScript se muestra el botón.
 *
 * @var string $action @var array<string, string> $fields @var string $provider
 */
?>
<div class="container-app max-w-md py-16 text-center">
    <div class="card p-8">
        <span class="mx-auto mb-4 flex size-14 items-center justify-center rounded-full bg-brand-soft text-2xl text-brand-ink"><?= icon('lock') ?></span>
        <h1 class="text-xl font-extrabold">Te estamos llevando al sitio de pago seguro</h1>
        <p class="mt-2 text-sm text-muted">Si no avanza solo, pulsa el botón.</p>

        <form action="<?= esc($action, 'attr') ?>" method="post" data-autosubmit class="mt-6">
            <?php foreach ($fields as $name => $value): ?><input type="hidden" name="<?= esc((string) $name, 'attr') ?>" value="<?= esc((string) $value, 'attr') ?>"><?php endforeach; ?>
            <button type="submit" class="btn-primary w-full">Continuar al pago</button>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?><script src="<?= asset('js/auto-submit.js') ?>" defer></script><?= $this->endSection() ?>
