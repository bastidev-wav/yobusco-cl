<?php
/**
 * Panel del asistente con IA. Sugiere; el usuario decide.
 *
 * @var string $mode 'listing' (mejorar título/descripción/etiquetas) | 'quote' (redactar la propuesta)
 * @var string|null $type tipo de publicación (modo listing)
 * @var int|null $categoryId categoría elegida (modo listing)
 * @var int|null $requestId solicitud a cotizar (modo quote)
 */
$mode = $mode ?? 'listing';
$user = current_user();
if ($user === null) {
    return;
}

$ai = service('aiAssistant')->availability($user->id);

// Apagado o sin configurar: no se muestra nada (no hay nada que el usuario pueda hacer).
if (in_array($ai['reason'], ['disabled', 'not_configured'], true)) {
    return;
}
?>
<?php if ($ai['reason'] === 'plan'): ?>
    <p class="flex items-center gap-2 rounded-2xl border border-dashed border-line px-4 py-3 text-sm text-muted"><?= icon('wand-magic-sparkles', 'text-brand') ?>
        <span><?= $mode === 'quote' ? 'Redacta tu propuesta con IA' : 'Mejora tu texto con IA' ?>: disponible en planes PRO y superiores. <a class="font-semibold text-brand-ink underline" href="<?= site_url('planes') ?>">Ver planes</a></span></p>
    <?php return; ?>
<?php endif; ?>

<div class="rounded-2xl border border-brand/30 bg-brand-soft/40 p-4" aria-label="Asistente con IA"
     x-data="aiAssist({ mode: '<?= esc($mode, 'js') ?>', url: '<?= site_url($mode === 'quote' ? 'api/ia/redactar-cotizacion' : 'api/ia/mejorar-publicacion') ?>', type: '<?= esc((string) ($type ?? ''), 'js') ?>', categoryId: <?= (int) ($categoryId ?? 0) ?>, requestId: <?= (int) ($requestId ?? 0) ?>, remaining: <?= (int) $ai['remaining'] ?>, blocked: <?= $ai['ok'] ? 'false' : 'true' ?>, blockedMessage: '<?= esc((string) $ai['message'], 'js') ?>' })">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <p class="flex items-center gap-2 text-sm font-bold"><?= icon('wand-magic-sparkles', 'text-brand') ?>Asistente con IA</p>
            <p class="text-xs text-muted"><?= $mode === 'quote' ? 'Genera un borrador de tu propuesta. Revísalo y complétalo antes de enviar.' : 'Mejora la redacción y sugiere qué datos agregar. Tú decides qué usar.' ?></p>
        </div>
        <button type="button" class="btn-outline btn-sm" @click="run()" :disabled="busy || blocked">
            <span x-show="!busy"><?= $mode === 'quote' ? 'Redactar borrador' : 'Mejorar mi texto' ?></span><span x-cloak x-show="busy">Pensando…</span>
        </button>
    </div>

    <p x-cloak x-show="blocked" class="mt-3 text-sm text-warning" x-text="blockedMessage"></p>
    <p x-cloak x-show="error" class="mt-3 text-sm text-danger" role="alert" x-text="error"></p>

    <?php if ($mode === 'listing'): ?>
        <div x-cloak x-show="suggestion" class="mt-4 space-y-3 rounded-xl bg-surface p-4 text-sm">
            <div><p class="text-xs font-bold uppercase tracking-wide text-muted">Título sugerido</p><p class="mt-1 font-semibold" x-text="suggestion?.title"></p>
                <button type="button" class="btn-ghost btn-sm mt-1" @click="apply('title', suggestion.title)">Usar este título</button></div>
            <div><p class="text-xs font-bold uppercase tracking-wide text-muted">Descripción sugerida</p><p class="mt-1 whitespace-pre-line text-muted" x-text="suggestion?.description"></p>
                <button type="button" class="btn-ghost btn-sm mt-1" @click="apply('description', suggestion.description)">Usar esta descripción</button></div>
            <div x-show="suggestion?.tags?.length"><p class="text-xs font-bold uppercase tracking-wide text-muted">Etiquetas</p><p class="mt-1" x-text="suggestion?.tags?.join(', ')"></p>
                <button type="button" class="btn-ghost btn-sm mt-1" @click="apply('tags', suggestion.tags.join(', '))">Usar estas etiquetas</button></div>
            <div x-show="suggestion?.missing?.length"><p class="text-xs font-bold uppercase tracking-wide text-muted">Datos que podrías agregar</p>
                <ul class="mt-1 list-disc space-y-0.5 pl-5 text-muted"><template x-for="m in suggestion?.missing || []" :key="m"><li x-text="m"></li></template></ul></div>
        </div>
    <?php endif; ?>
    <p class="mt-3 text-[11px] text-muted">Las sugerencias las genera una IA y pueden contener errores: verifica que todo sea cierto. Para generarlas enviamos tu texto a un proveedor de IA sin tus datos de contacto. Te quedan <strong x-text="remaining"></strong> usos hoy.</p>
</div>
