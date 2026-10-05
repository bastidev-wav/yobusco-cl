<?= $this->extend('layouts/main') ?>

<?= $this->section('head') ?>
<?php if (in_array($step['key'], ['location'], true)): ?><link rel="stylesheet" href="<?= asset('vendor/leaflet/leaflet.css') ?>"><?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
/**
 * Carcasa del asistente: progreso, formulario del paso y acciones (atrás / guardar borrador / continuar).
 * @var \App\Entities\Listing $listing @var array $step @var list<array> $steps
 */
$total   = count($steps);
$percent = (int) round(($step['number'] - 1) / max($total - 1, 1) * 100);
$final   = $step['final'];
$typeEnum = $listing->typeEnum();
$flowTitle = match ($typeEnum->flow()) { 'property' => 'Publicar propiedad', 'service' => 'Publicar servicio', 'request' => 'Publicar solicitud', default => 'Publicar ' . mb_strtolower($typeEnum->label()) };
?>
<div class="container-app max-w-4xl py-6 sm:py-10">
    <!-- Progreso -->
    <header class="mb-8">
        <div class="mb-3 flex items-center justify-between gap-3">
            <p class="text-sm font-bold text-brand-ink"><?= esc($flowTitle) ?> · Paso <?= (int) $step['number'] ?> de <?= $total ?></p>
            <a href="<?= site_url('cuenta/publicaciones') ?>" class="text-sm font-semibold text-muted hover:text-fg"><?= icon('xmark') ?> Salir</a>
        </div>
        <div class="h-2 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuenow="<?= (int) $step['number'] ?>" aria-valuemin="1" aria-valuemax="<?= $total ?>" aria-label="Progreso de la publicación">
            <div class="h-full rounded-full bg-brand transition-all duration-500" x-data :style="{ width: '<?= max($percent, 6) ?>%' }"></div>
        </div>
        <ol class="mt-4 hidden gap-1 overflow-x-auto md:flex" aria-label="Pasos">
            <?php foreach ($steps as $s):
                $done = $s['number'] < $step['number'];
                $cur  = $s['key'] === $step['key']; ?>
                <li class="min-w-0 flex-1">
                    <a href="<?= $done || $s['number'] <= $listing->wizard_step || $listing->wizard_step >= 99 ? site_url('publicar/' . $listing->id . '/paso/' . $s['key']) : '#' ?>"
                       class="flex flex-col items-center gap-1.5 rounded-xl px-1 py-2 text-center text-[11px] font-semibold <?= $cur ? 'text-brand-ink' : ($done ? 'text-fg' : 'pointer-events-none text-muted') ?>" <?= $cur ? 'aria-current="step"' : '' ?>>
                        <span class="flex size-8 items-center justify-center rounded-full text-xs <?= $cur ? 'bg-brand text-on-brand' : ($done ? 'bg-success-soft text-success' : 'bg-surface-2 text-muted') ?>"><?= $done ? icon('check') : (int) $s['number'] ?></span>
                        <span class="truncate"><?= esc($s['title']) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ol>
    </header>

    <form action="<?= site_url('publicar/' . $listing->id . '/paso/' . $step['key']) ?>" method="post" enctype="multipart/form-data" novalidate class="space-y-6"><?= csrf_field() ?>
        <section class="card p-5 sm:p-8" aria-labelledby="step-title">
            <div class="mb-6 flex items-start gap-4">
                <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-brand-soft text-xl text-brand-ink"><?= icon($step['icon']) ?></span>
                <div><h1 id="step-title" class="text-xl font-extrabold tracking-tight sm:text-2xl"><?= esc($step['title']) ?></h1></div>
            </div>
            <?php $stepErrors = array_filter($errors, static fn ($e, $k): bool => $k !== '_', ARRAY_FILTER_USE_BOTH); if ($stepErrors !== []): ?>
                <div class="mb-6 rounded-2xl border border-danger/30 bg-danger-soft p-4 text-sm" role="alert"><p class="mb-1 font-bold text-danger"><?= icon('circle-exclamation') ?> Revisa estos puntos</p><ul class="list-disc space-y-0.5 pl-5"><?php foreach ($stepErrors as $e): ?><li><?= esc(is_array($e) ? implode(' ', $e) : $e) ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>

            <?php if (in_array($step['key'], ['info', 'what', 'description'], true)): ?>
                <div class="mb-6"><?= component('ai_assist', ['mode' => 'listing', 'type' => $listing->type, 'categoryId' => (int) $listing->category_id]) ?></div>
            <?php endif; ?>

            <?= view('publish/steps/' . $step['key'], get_defined_vars()) ?>
        </section>

        <!-- Acciones -->
        <div class="sticky bottom-20 z-20 flex flex-col-reverse gap-3 rounded-2xl border border-line bg-surface/95 p-3 shadow-pop backdrop-blur sm:flex-row sm:items-center sm:justify-between md:bottom-4">
            <div class="flex gap-2">
                <?php if ($prev): ?><a href="<?= site_url('publicar/' . $listing->id . '/paso/' . $prev) ?>" class="btn-ghost"><?= icon('arrow-left') ?>Atrás</a><?php endif; ?>
                <button type="submit" name="action" value="draft" class="btn-outline"><?= icon('floppy-disk') ?>Guardar borrador</button>
            </div>
            <button type="submit" name="action" value="next" class="btn-primary btn-lg"><?php if ($final): ?><?= icon('rocket') ?>Publicar ahora<?php else: ?>Continuar<?= icon('arrow-right') ?><?php endif; ?></button>
        </div>
    </form>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= asset('js/wizard.js') ?>" defer></script>
<script src="<?= asset('js/map.js') ?>" defer></script>
<?php if (in_array($step['key'], ['info', 'what', 'description'], true)): ?><script src="<?= asset('js/ai.js') ?>" defer></script><?php endif; ?>
<?php if ($step['key'] === 'location'): ?><script src="<?= asset('vendor/leaflet/leaflet.js') ?>" defer></script><?php endif; ?>
<?= $this->endSection() ?>
