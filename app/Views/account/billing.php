<?= $this->extend('layouts/account') ?>

<?= $this->section('account') ?>
<?php
/**
 * Facturación del cliente.
 * @var array<string,mixed> $profile @var list<\App\Entities\TaxDocument> $documents @var bool $enabled
 * @var array<int,array<string,mixed>> $regions @var list<array<string,mixed>> $communes
 */
$p = static fn (string $k, $d = '') => old($k, $profile[$k] ?? $d);
$byRegion = [];
foreach ($communes as $c) {
    $byRegion[(int) $c['region_id']][] = $c;
}
$type = old('document_type', $profile['document_type'] ?? 'boleta');
$statusBadge = ['pending' => ['En emisión', 'badge-warning'], 'issued' => ['Emitido', 'badge-success'], 'voided' => ['Anulado', 'badge-neutral']];
?>
<?= component('page_header', ['title' => 'Facturación', 'subtitle' => 'Elige si quieres boleta o factura y descarga tus documentos tributarios.']) ?>
<?= component('form_errors') ?>

<?php if (! $enabled): ?>
    <p class="mb-5 rounded-2xl bg-info-soft p-4 text-sm text-info"><?= icon('circle-info') ?> Por ahora no emitimos documentos tributarios desde la plataforma. Escríbenos si necesitas un comprobante.</p>
<?php endif; ?>

<div class="space-y-6">
    <section class="card p-6" aria-labelledby="datos-facturacion">
        <h2 id="datos-facturacion" class="text-base font-bold">¿Boleta o factura?</h2>
        <p class="mt-1 text-sm text-muted">Los cambios se aplican a tus <strong>próximos pagos</strong>. Un documento ya emitido no se puede modificar: si necesitas corregirlo, escríbenos y emitimos una nota de crédito y uno nuevo.</p>

        <form action="<?= site_url('cuenta/facturacion') ?>" method="post" class="mt-5 space-y-5" novalidate x-data="{ type: '<?= esc($type, 'js') ?>' }"><?= csrf_field() ?>
            <fieldset class="grid gap-3 sm:grid-cols-2">
                <legend class="sr-only">Tipo de documento</legend>
                <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-line p-4 has-[:checked]:border-brand has-[:checked]:bg-brand-soft">
                    <input type="radio" name="document_type" value="boleta" x-model="type" class="mt-1">
                    <span><span class="block font-bold">Boleta</span><span class="text-sm text-muted">Para personas y consumo propio. No necesitas dar más datos.</span></span>
                </label>
                <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-line p-4 has-[:checked]:border-brand has-[:checked]:bg-brand-soft">
                    <input type="radio" name="document_type" value="factura" x-model="type" class="mt-1">
                    <span><span class="block font-bold">Factura</span><span class="text-sm text-muted">Para empresas y contribuyentes que usan el IVA como crédito fiscal.</span></span>
                </label>
            </fieldset>

            <div x-cloak x-show="type === 'factura'" class="space-y-4 rounded-2xl bg-surface-2 p-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="tax_id">RUT</label>
                        <input id="tax_id" name="tax_id" class="input <?= field_error('tax_id') ? 'input-invalid' : '' ?>" placeholder="76.123.456-7" maxlength="12" autocomplete="off"
                               x-data="{ v: '<?= esc((string) $p('tax_id'), 'js') ?>' }" x-model="v" @input="v = YB.formatRut(v)">
                        <?php if (field_error('tax_id')): ?><p class="field-error" role="alert"><?= esc(field_error('tax_id')) ?></p><?php else: ?><p class="hint">Se guarda cifrado.</p><?php endif; ?>
                    </div>
                    <?= component('input', ['name' => 'legal_name', 'label' => 'Razón social o nombre', 'value' => $p('legal_name'), 'autocomplete' => 'organization']) ?>
                    <?= component('input', ['name' => 'activity', 'label' => 'Giro', 'value' => $p('activity'), 'hint' => 'Actividad económica, tal como figura en el SII.']) ?>
                    <?= component('input', ['name' => 'address', 'label' => 'Dirección', 'value' => $p('address'), 'autocomplete' => 'street-address']) ?>
                    <div>
                        <label class="label" for="commune_id">Comuna</label>
                        <select id="commune_id" name="commune_id" class="select <?= field_error('commune_id') ? 'input-invalid' : '' ?>"><option value="">Selecciona una comuna</option>
                            <?php foreach ($regions as $rid => $r): if (empty($byRegion[$rid])) { continue; } ?>
                                <optgroup label="<?= esc($r['name'], 'attr') ?>"><?php foreach ($byRegion[$rid] as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (string) $p('commune_id') === (string) $c['id'] ? 'selected' : '' ?>><?= esc($c['name']) ?></option><?php endforeach; ?></optgroup>
                            <?php endforeach; ?>
                        </select>
                        <?php if (field_error('commune_id')): ?><p class="field-error" role="alert"><?= esc(field_error('commune_id')) ?></p><?php endif; ?>
                    </div>
                    <?= component('input', ['name' => 'email', 'label' => 'Correo para el documento (opcional)', 'type' => 'email', 'value' => $p('email'), 'hint' => 'Si lo dejas vacío usamos el correo de tu cuenta.']) ?>
                </div>
            </div>

            <div class="flex justify-end"><button class="btn-primary"><?= icon('floppy-disk') ?>Guardar</button></div>
        </form>
    </section>

    <section aria-labelledby="documentos">
        <h2 id="documentos" class="mb-3 text-base font-bold">Mis documentos</h2>
        <?php if ($documents === []): ?>
            <?= component('empty_state', ['title' => 'Aún no tienes documentos', 'text' => 'Cuando pagues un plan o compres créditos, tu boleta o factura aparecerá aquí.', 'icon' => 'file-invoice']) ?>
        <?php else: ?>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Tabla de datos (desplazable)"><table class="table">
                <thead><tr><th>Fecha</th><th>Documento</th><th>Detalle</th><th class="text-right">Total</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
                <tbody><?php foreach ($documents as $d): [$sl, $sc] = $statusBadge[$d->status] ?? [$d->status, 'badge-neutral']; ?>
                    <tr>
                        <td class="whitespace-nowrap"><?= esc(date_es((string) ($d->issued_at ?? $d->created_at))) ?></td>
                        <td><?= esc($d->label()) ?><?php if ($d->folio): ?><span class="block text-xs text-muted">N° <?= (int) $d->folio ?></span><?php endif; ?></td>
                        <td class="max-w-[16rem]"><span class="block truncate"><?= esc((string) $d->description) ?></span></td>
                        <td class="whitespace-nowrap text-right font-semibold"><?= $d->isCreditNote() ? '−' : '' ?><?= esc(money($d->total_amount)) ?></td>
                        <td><span class="<?= $sc ?>"><?= esc($sl) ?></span></td>
                        <td class="text-right"><?php if ($d->isIssued() && $d->raw('pdf_uuid')): ?><a class="btn-ghost btn-sm" href="<?= esc(media_url((string) $d->raw('pdf_uuid'), 'download'), 'attr') ?>"><?= icon('download') ?>PDF</a><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?></tbody>
            </table></div>
            <p class="mt-3 text-xs text-muted">«En emisión» significa que ya registramos tu pago y estamos emitiendo el documento en el SII; te avisaremos por correo cuando esté listo.</p>
        <?php endif; ?>
    </section>
</div>
<?= $this->endSection() ?>
