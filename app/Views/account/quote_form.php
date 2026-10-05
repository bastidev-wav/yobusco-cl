<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
/** @var \App\Entities\Listing $request @var \App\Entities\Quote|null $quote @var list<\App\Entities\Listing> $services */
$q   = $quote;
$val = static fn (string $k, $default = '') => old($k, $q?->{$k} ?? $default);
$included = array_values(array_filter(preg_split('/\r\n|\r|\n/', (string) old('included_services', implode("\n", $q?->included_services ?? [])))));
?>
<div class="container-app max-w-5xl py-8">
    <div class="mb-4"><?= component('breadcrumb', ['items' => [['label' => 'Solicitudes', 'url' => site_url('solicitudes')], ['label' => (string) $request->title, 'url' => $request->url()], ['label' => 'Cotizar']]]) ?></div>

    <div class="grid gap-8 lg:grid-cols-[1fr_20rem]">
        <form action="<?= site_url('solicitudes/' . $request->id . '/cotizar') ?>" method="post" enctype="multipart/form-data" class="card space-y-6 p-6 sm:p-8" novalidate><?= csrf_field() ?>
            <header><h1 class="text-2xl font-extrabold tracking-tight"><?= $q ? 'Editar mi cotización' : 'Enviar cotización' ?></h1><p class="mt-1 text-sm text-muted">Sé claro con el precio, el plazo y lo que incluye: así el solicitante puede compararte con confianza.</p></header>
            <?= component('form_errors') ?>
            <?php if (! $gate->allowed && ! $q): ?><div class="rounded-2xl bg-warning-soft p-4 text-sm text-warning"><?= icon('triangle-exclamation') ?> <?= esc($gate->reason) ?> <a class="font-bold underline" href="<?= site_url('planes') ?>">Ver planes</a></div><?php endif; ?>

            <div class="grid gap-4 sm:grid-cols-[1fr_10rem]">
                <?= component('input', ['name' => 'price', 'label' => 'Precio total', 'value' => $val('price', '') !== '' ? (string) (float) $val('price') : '', 'required' => true, 'attrs' => 'inputmode="decimal"', 'placeholder' => '0', 'hint' => 'Puedes usar puntos de miles, ej: 450.000']) ?>
                <?= component('select', ['name' => 'currency', 'label' => 'Moneda', 'options' => ['CLP' => 'CLP', 'UF' => 'UF', 'USD' => 'USD'], 'value' => $val('currency', 'CLP')]) ?>
            </div>
            <?= component('ai_assist', ['mode' => 'quote', 'requestId' => $request->id]) ?>
            <?= component('textarea', ['name' => 'description', 'label' => 'Tu propuesta', 'value' => $val('description'), 'required' => true, 'max' => 3000, 'rows' => 7, 'hint' => 'Explica cómo resolverías lo que necesita. No incluyas teléfonos ni correos: la conversación continúa por el chat.']) ?>

            <div class="grid gap-4 sm:grid-cols-3">
                <?= component('input', ['name' => 'duration_text', 'label' => 'Plazo / duración', 'value' => $val('duration_text'), 'placeholder' => 'Ej: 2 semanas']) ?>
                <?= component('input', ['name' => 'estimated_date', 'label' => 'Fecha estimada', 'type' => 'date', 'value' => $val('estimated_date'), 'attrs' => 'min="' . date('Y-m-d') . '"']) ?>
                <?= component('input', ['name' => 'valid_until', 'label' => 'Válida hasta', 'type' => 'date', 'value' => $val('valid_until', date('Y-m-d', strtotime('+14 days'))), 'attrs' => 'min="' . date('Y-m-d') . '"']) ?>
            </div>

            <div x-data="lineList({ lines: <?= json_attr($included) ?>, max: 15 })">
                <p class="label">Servicios incluidos</p>
                <div class="space-y-2"><template x-for="(l, i) in lines" :key="i"><div class="flex gap-2"><input type="text" class="input" x-model="lines[i]" maxlength="140" placeholder="Ej: Visita técnica gratuita"><button type="button" class="btn-icon shrink-0" @click="remove(i)" aria-label="Quitar"><?= icon('trash') ?></button></div></template></div>
                <button type="button" class="btn-ghost btn-sm mt-2" @click="add()" x-show="lines.length < max"><?= icon('plus') ?>Agregar</button>
                <input type="hidden" name="included_services" :value="joined">
            </div>

            <?= component('textarea', ['name' => 'conditions', 'label' => 'Condiciones (opcional)', 'value' => $val('conditions'), 'max' => 2000, 'rows' => 3, 'placeholder' => 'Forma de pago, garantía, exclusiones…']) ?>

            <?php if ($services !== []): ?>
                <div><label class="label" for="svc">Servicio relacionado (mejora tu puntaje de coincidencia)</label>
                    <select id="svc" name="service_listing_id" class="select"><option value="">Ninguno</option><?php foreach ($services as $s): ?><option value="<?= $s->id ?>" <?= selected($s->id, $val('service_listing_id')) ?>><?= esc((string) $s->title) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>

            <div><label class="label" for="att">Adjuntos (opcional)</label><input id="att" type="file" name="attachments[]" multiple class="input" accept=".pdf,.doc,.docx,.xls,.xlsx,.txt,image/*"><p class="hint">Hasta 5 archivos: PDF, Word, Excel, texto o imágenes (10 MB máx. cada uno).</p>
                <?php foreach ($attachments as $a): ?><p class="mt-1 text-xs text-muted"><?= icon('paperclip') ?> <?= esc($a['original_name']) ?> (ya adjunto)</p><?php endforeach; ?></div>

            <div class="flex flex-col gap-3 border-t border-line pt-5 sm:flex-row sm:justify-end"><a href="<?= esc($request->url(), 'attr') ?>" class="btn-ghost">Cancelar</a><button type="submit" class="btn-primary btn-lg" <?= (! $gate->allowed && ! $q) ? 'disabled' : '' ?>><?= icon('paper-plane') ?><?= $q ? 'Guardar cambios' : 'Enviar cotización' ?></button></div>
        </form>

        <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
            <div class="card p-5">
                <p class="mb-2 text-xs font-bold uppercase tracking-wide text-muted">La solicitud</p>
                <h2 class="font-bold"><?= esc((string) $request->title) ?></h2>
                <p class="mt-1 text-sm font-semibold"><?= esc(price_label($request)) ?></p>
                <p class="mt-1 text-xs text-muted"><?= icon('location-dot') ?> <?= esc($request->raw('commune_name')) ?> · <?= plural_es((int) $request->quotes_count, 'cotización', 'cotizaciones') ?></p>
                <p class="mt-3 line-clamp-6 whitespace-pre-line text-sm text-muted"><?= esc((string) $request->description) ?></p>
                <?php if (! empty($details['request']['requirements'])): ?><ul class="mt-3 space-y-1 text-xs"><?php foreach ($details['request']['requirements'] as $r): ?><li class="flex gap-2"><span class="text-success"><?= icon('check') ?></span><?= esc($r) ?></li><?php endforeach; ?></ul><?php endif; ?>
            </div>
            <?= component('safety_notice', ['text' => 'Nunca pidas ni aceptes pagos fuera de YoBusco antes de concretar el servicio.']) ?>
        </aside>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?><script src="<?= asset('js/wizard.js') ?>" defer></script><script src="<?= asset('js/ai.js') ?>" defer></script><?= $this->endSection() ?>
