<?= $this->extend('layouts/admin') ?>

<?= $this->section('admin') ?>
<?php
/**
 * Detalle de un documento tributario.
 * @var \App\Entities\TaxDocument $doc @var \App\Entities\Payment|null $payment @var \App\Entities\User|null $buyer @var string|null $buyerRut
 * @var \App\Entities\TaxDocument|null $reference @var \App\Entities\MediaAsset|null $pdf @var array<string,string> $issuer @var float $vatRate
 */
$statusBadge = ['pending' => ['Por emitir', 'badge-warning'], 'issued' => ['Emitido', 'badge-success'], 'voided' => ['Anulado', 'badge-neutral']];
[$sl, $sc]   = $statusBadge[$doc->status] ?? [$doc->status, 'badge-neutral'];
$isFactura   = $doc->kind === 'factura';
$isNote      = $doc->isCreditNote();
$isTest      = $payment !== null && $payment->provider === 'mock';
$rate        = rtrim(rtrim(number_format((float) $doc->vat_rate, 2, ',', ''), '0'), ',');

/** Fila con botón para copiar el valor y pegarlo en el formulario del SII. */
$row = static function (string $label, ?string $value) {
    if ($value === null || $value === '') {
        return '';
    }

    return '<div class="flex items-center justify-between gap-3 border-b border-line py-2 last:border-0" x-data="{ ok: false }">'
        . '<dt class="shrink-0 text-xs text-muted">' . esc($label) . '</dt>'
        . '<dd class="min-w-0 flex-1 break-words text-right text-sm font-semibold">' . esc($value) . '</dd>'
        . '<button type="button" class="btn-ghost btn-sm shrink-0" data-v="' . esc($value, 'attr') . '" @click="navigator.clipboard.writeText($el.dataset.v).then(() => { ok = true; setTimeout(() => ok = false, 1500) })" aria-label="Copiar ' . esc($label, 'attr') . '">'
        . '<span x-show="!ok">Copiar</span><span x-cloak x-show="ok">¡Copiado!</span></button></div>';
};
?>
<?= component('page_header', ['title' => $doc->label() . ' #' . $doc->id, 'subtitle' => 'Código SII ' . $doc->dte_code . ($doc->folio ? ' · Folio ' . $doc->folio : ''), 'actions' => '<a class="btn-outline" href="' . site_url('admin/documentos') . '">' . icon('arrow-left') . 'Documentos</a>']) ?>
<?= component('form_errors') ?>

<?php if ($isTest): ?><p class="mb-5 rounded-2xl bg-warning-soft p-4 text-sm text-warning"><?= icon('triangle-exclamation') ?> Este pago se hizo con la <strong>pasarela de prueba</strong> (no entró dinero real). No corresponde emitir el documento en el SII: anúlalo.</p><?php endif; ?>

<div class="grid gap-6 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
    <div class="space-y-6">
        <section class="card p-6" aria-labelledby="datos">
            <div class="mb-1 flex items-center justify-between gap-3"><h2 id="datos" class="text-base font-bold">Datos para emitir en el SII</h2><span class="<?= $sc ?>"><?= $sl ?></span></div>
            <?php if ($doc->isPending()): ?>
                <ol class="mb-4 list-decimal space-y-1 pl-5 text-sm text-muted">
                    <li>Entra al <a class="font-semibold text-brand-ink underline" href="https://www.sii.cl" target="_blank" rel="noopener noreferrer">sitio del SII</a> con la clave tributaria del emisor y abre el sistema gratuito de emisión de <?= $isNote ? 'notas de crédito' : ($isFactura ? 'facturas' : 'boletas') ?>.</li>
                    <li>Copia los datos de abajo en el formulario y emite el documento.</li>
                    <li>Descarga el PDF, anota el folio y regístralos en el cuadro de la derecha: el cliente recibirá su documento.</li>
                </ol>
            <?php endif; ?>

            <h3 class="mt-4 text-xs font-bold uppercase tracking-wide text-muted">Receptor</h3>
            <dl>
                <?php if ($isFactura || ($isNote && $doc->raw('buyer_tax_id_encrypted'))): ?>
                    <?= $row('RUT', $buyerRut) ?>
                    <?= $row('Razón social', (string) $doc->raw('buyer_name')) ?>
                    <?= $row('Giro', (string) $doc->raw('buyer_activity')) ?>
                    <?= $row('Dirección', (string) $doc->raw('buyer_address')) ?>
                    <?= $row('Comuna', (string) $doc->raw('buyer_commune')) ?>
                <?php else: ?>
                    <div class="py-2 text-sm text-muted">Consumidor final: la boleta no lleva datos del receptor.</div>
                <?php endif; ?>
            </dl>

            <h3 class="mt-5 text-xs font-bold uppercase tracking-wide text-muted">Detalle</h3>
            <dl>
                <?= $row('Nombre del ítem', (string) $doc->description) ?>
                <?= $row('Cantidad', '1') ?>
                <?php if ($isFactura || $isNote): ?>
                    <?= $row('Precio unitario (neto)', (string) $doc->net_amount) ?>
                    <?= $row('Monto neto', (string) $doc->net_amount) ?>
                    <?= $row('IVA (' . $rate . '%)', (string) $doc->vat_amount) ?>
                    <?= $row('Total', (string) $doc->total_amount) ?>
                <?php else: ?>
                    <?= $row('Precio unitario (IVA incluido)', (string) $doc->total_amount) ?>
                    <?= $row('Total', (string) $doc->total_amount) ?>
                    <div class="pt-2 text-xs text-muted">Referencia: neto <?= esc(money($doc->net_amount)) ?> + IVA <?= esc(money($doc->vat_amount)) ?>. El SII los calcula solo.</div>
                <?php endif; ?>
            </dl>

            <?php if ($isNote && $reference !== null): ?>
                <h3 class="mt-5 text-xs font-bold uppercase tracking-wide text-muted">Referencia</h3>
                <dl>
                    <?= $row('Documento que anula', $reference->label() . ' N° ' . $reference->folio . ' (código ' . $reference->dte_code . ')') ?>
                    <?= $row('Tipo de referencia', 'Anula documento de referencia') ?>
                    <?= $row('Razón', (string) $doc->raw('reason')) ?>
                </dl>
            <?php endif; ?>

            <h3 class="mt-5 text-xs font-bold uppercase tracking-wide text-muted">Emisor (para verificar)</h3>
            <dl>
                <?= $row('Razón social', $issuer['name']) ?>
                <?= $row('RUT', $issuer['rut']) ?>
                <?= $row('Giro', $issuer['activity']) ?>
                <?= $row('Dirección', trim($issuer['address'] . ' ' . $issuer['commune'])) ?>
            </dl>
            <?php if ($issuer['rut'] === ''): ?><p class="mt-2 text-xs text-muted">Faltan los datos del emisor: complétalos en Configuración &gt; Facturación (SII).</p><?php endif; ?>
        </section>
    </div>

    <aside class="space-y-6">
        <section class="card p-6" aria-labelledby="pago">
            <h2 id="pago" class="mb-3 text-base font-bold">Pago y cliente</h2>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-muted">Cliente</dt><dd class="min-w-0 text-right"><a class="font-semibold hover:text-brand-ink" href="<?= site_url('admin/usuarios/' . $doc->user_id) ?>"><?= esc($buyer?->fullName() ?? '—') ?></a></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-muted">Correo</dt><dd class="min-w-0 break-all text-right"><?= esc((string) ($doc->raw('buyer_email') ?: $buyer?->email)) ?></dd></div>
                <?php if ($payment !== null): ?>
                    <div class="flex justify-between gap-3"><dt class="text-muted">Pagado</dt><dd class="font-semibold"><?= esc(money((float) $payment->amount, $payment->currency)) ?></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">Fecha de pago</dt><dd><?= esc(date_es((string) $payment->paid_at, true)) ?></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">Pasarela</dt><dd><?= esc($payment->provider) ?></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">Transacción</dt><dd class="break-all font-mono text-xs"><?= esc($payment->transaction_id) ?></dd></div>
                <?php endif; ?>
            </dl>
        </section>

        <?php if ($doc->isPending()): ?>
            <section class="card p-6" aria-labelledby="emitir">
                <h2 id="emitir" class="mb-1 text-base font-bold">Registrar emisión</h2>
                <p class="mb-3 text-sm text-muted">Cuando ya lo emitiste en el SII.</p>
                <form action="<?= site_url('admin/documentos/' . $doc->id . '/emitir') ?>" method="post" enctype="multipart/form-data" class="space-y-3" x-data="confirmForm('¿Registrar el documento y avisar al cliente?')" @submit="submit($event)"><?= csrf_field() ?>
                    <div><label class="label" for="folio">Folio</label><input id="folio" name="folio" type="number" min="1" max="2147483647" class="input" required inputmode="numeric"></div>
                    <div><label class="label" for="pdf">PDF del documento</label><input id="pdf" name="pdf" type="file" accept="application/pdf,.pdf" class="input" required><p class="hint">Máx. 10 MB.</p></div>
                    <button class="btn-primary w-full"><?= icon('paper-plane') ?>Registrar y avisar</button>
                </form>
            </section>
            <?php if (! $isNote): ?>
            <section class="card p-6" aria-labelledby="actualizar">
                <h2 id="actualizar" class="text-base font-bold">¿El cliente cambió sus datos?</h2>
                <p class="mt-1 text-sm text-muted">Si pidió factura (o cambió su RUT o razón social) después de pagar, rehaz este documento con sus datos de facturación actuales.</p>
                <form action="<?= site_url('admin/documentos/' . $doc->id . '/actualizar') ?>" method="post" class="mt-3"><?= csrf_field() ?><button class="btn-outline w-full"><?= icon('rotate') ?>Actualizar con los datos actuales</button></form>
            </section>
            <?php endif; ?>
            <section class="card p-6" aria-labelledby="anular" x-data="{ open: false }">
                <h2 id="anular" class="text-base font-bold">No corresponde emitirlo</h2>
                <p class="mt-1 text-sm text-muted">Pagos de prueba, duplicados o errores. Esto no se puede deshacer.</p>
                <button type="button" class="btn-outline mt-3 w-full" @click="open = !open" x-show="!open">Anular documento</button>
                <form x-cloak x-show="open" action="<?= site_url('admin/documentos/' . $doc->id . '/anular') ?>" method="post" class="mt-3 space-y-3" x-data="confirmForm('¿Anular este documento? No se emitirá en el SII.')" @submit="submit($event)"><?= csrf_field() ?>
                    <div><label class="label" for="reason">Motivo</label><input id="reason" name="reason" class="input" minlength="5" maxlength="250" required placeholder="Ej.: pago de prueba"></div>
                    <button class="btn-danger w-full">Anular</button>
                </form>
            </section>
        <?php elseif ($doc->isIssued()): ?>
            <section class="card p-6">
                <h2 class="mb-3 text-base font-bold">Emitido</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-muted">Folio</dt><dd class="font-semibold"><?= (int) $doc->folio ?></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">Fecha</dt><dd><?= esc(date_es((string) $doc->issued_at, true)) ?></dd></div>
                </dl>
                <?php if ($pdf !== null): ?><a class="btn-outline mt-4 w-full" href="<?= esc(media_url($pdf->uuid, 'download'), 'attr') ?>"><?= icon('download') ?>Descargar PDF</a><?php endif; ?>
            </section>
        <?php else: ?>
            <section class="card p-6"><h2 class="mb-1 text-base font-bold">Anulado</h2><p class="text-sm text-muted"><?= esc((string) $doc->raw('reason')) ?></p></section>
        <?php endif; ?>
    </aside>
</div>
<?= $this->endSection() ?>
