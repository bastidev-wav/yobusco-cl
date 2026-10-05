<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="container-app max-w-xl py-14">
    <div class="card p-8 text-center">
        <?php if ($payment->isPaid()): ?>
            <span class="mx-auto mb-4 flex size-16 items-center justify-center rounded-full bg-success-soft text-3xl text-success"><?= icon('circle-check') ?></span>
            <h1 class="text-2xl font-extrabold">¡Pago recibido!</h1>
            <p class="mt-2 text-muted">Registramos <?= esc(money($payment->amount)) ?> por «<?= esc($payment->metadata['description'] ?? 'tu compra') ?>». Ya está activo en tu cuenta.</p>
        <?php elseif ($payment->status === 'pending' || $payment->status === 'authorized'): ?>
            <span class="mx-auto mb-4 flex size-16 items-center justify-center rounded-full bg-warning-soft text-3xl text-warning"><?= icon('hourglass-half') ?></span>
            <h1 class="text-2xl font-extrabold">Estamos confirmando tu pago</h1>
            <p class="mt-2 text-muted">Cuando el proveedor confirme la transacción verás el resultado reflejado en tu cuenta.</p>
        <?php else: ?>
            <span class="mx-auto mb-4 flex size-16 items-center justify-center rounded-full bg-danger-soft text-3xl text-danger"><?= icon('circle-xmark') ?></span>
            <h1 class="text-2xl font-extrabold"><?= $payment->status === 'cancelled' ? 'Pago cancelado' : 'No pudimos procesar el pago' ?></h1>
            <p class="mt-2 text-muted"><?= esc($payment->raw('failure_reason') ?: 'Puedes intentarlo nuevamente cuando quieras.') ?></p>
        <?php endif; ?>
        <p class="mt-4 font-mono text-xs text-muted">Transacción <?= esc($payment->transaction_id) ?></p>
        <div class="mt-6 flex flex-col gap-2 sm:flex-row sm:justify-center">
            <a href="<?= esc($nextUrl, 'attr') ?>" class="btn-primary">Ir a mi cuenta</a>
            <a href="<?= site_url('planes') ?>" class="btn-outline">Ver planes</a>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
