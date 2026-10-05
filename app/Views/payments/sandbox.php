<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="container-app max-w-xl py-14">
    <div class="rounded-2xl border-2 border-dashed border-info bg-info-soft p-4 text-center text-sm font-semibold text-info" role="status">
        <?= icon('flask') ?> ENTORNO DE PRUEBA · Pasarela simulada · No se cobra dinero real
    </div>

    <div class="card mt-6 p-7">
        <h1 class="text-xl font-extrabold">Resumen de tu compra</h1>
        <dl class="mt-5 space-y-3 text-sm">
            <div class="flex justify-between gap-4"><dt class="text-muted">Concepto</dt><dd class="text-right font-semibold"><?= esc($payment->metadata['description'] ?? 'Compra') ?></dd></div>
            <div class="flex justify-between gap-4"><dt class="text-muted">Transacción</dt><dd class="font-mono text-xs"><?= esc($payment->transaction_id) ?></dd></div>
            <div class="flex justify-between gap-4 border-t border-line pt-3 text-base"><dt class="font-bold">Total</dt><dd class="text-2xl font-extrabold"><?= esc(money($payment->amount)) ?></dd></div>
        </dl>

        <?php if ($payment->isFinal()): ?>
            <p class="mt-6 rounded-xl bg-surface-2 p-3 text-sm">Esta transacción ya fue procesada (<?= esc($payment->status) ?>).</p>
            <a href="<?= site_url('pagos/retorno/' . $payment->transaction_id) ?>" class="btn-primary mt-4 w-full">Ver resultado</a>
        <?php else: ?>
            <p class="mt-6 text-sm text-muted">Elige el resultado que quieres simular para probar el flujo completo (activación de plan, abono de créditos, notificaciones y correos).</p>
            <?php $cardUpdate = ! empty($payment->metadata['card_update']); ?>
            <form action="<?= site_url('pagos/sandbox/' . $payment->transaction_id) ?>" method="post" class="mt-4 grid gap-3"><?= csrf_field() ?>
                <?php if (! empty($payment->metadata['save_method'])): ?>
                    <fieldset class="grid gap-2 rounded-xl border border-line p-3">
                        <legend class="px-1 text-xs font-bold uppercase tracking-wide text-muted">Tarjeta para la renovación automática</legend>
                        <?php $first = true; foreach (\App\Services\Payments\MockPaymentGateway::CARDS as $key => $card): ?>
                            <label class="flex cursor-pointer items-center gap-2 text-sm"><input type="radio" name="card" value="<?= esc($key, 'attr') ?>" class="size-4 accent-brand" <?= $first ? 'checked' : '' ?>><span><?= esc($card['label']) ?></span></label>
                        <?php $first = false; endforeach; ?>
                    </fieldset>
                <?php endif; ?>
                <button name="outcome" value="approve" class="btn-primary btn-lg"><?= icon('circle-check') ?><?= $cardUpdate ? 'Simular tarjeta registrada' : 'Simular pago exitoso' ?></button>
                <button name="outcome" value="reject" class="btn-outline"><?= icon('circle-xmark') ?><?= $cardUpdate ? 'Simular tarjeta rechazada' : 'Simular pago rechazado' ?></button>
                <button name="outcome" value="cancel" class="btn-ghost">Cancelar y volver</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?= $this->endSection() ?>
