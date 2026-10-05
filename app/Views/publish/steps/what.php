<?php /** Paso: ¿qué buscas? (solicitud). @var \App\Entities\Listing $listing @var array $requestForm */
$cfg = platform();
?>
<div class="space-y-6">
    <?= component('input', ['name' => 'title', 'label' => '¿Qué estás buscando?', 'value' => old('title', $listing->title), 'required' => true, 'placeholder' => 'Ej: Busco fotógrafo para matrimonio en Concepción', 'hint' => 'Una frase clara. Entre ' . $cfg->titleMinLength . ' y ' . $cfg->titleMaxLength . ' caracteres.', 'attrs' => 'maxlength="' . $cfg->titleMaxLength . '" autofocus']) ?>
    <div class="rounded-2xl bg-brand-soft p-5 text-sm">
        <p class="font-bold text-brand-ink"><?= icon('lightbulb') ?> Ejemplos que funcionan</p>
        <ul class="mt-2 list-disc space-y-1 pl-5 text-muted"><li>Busco casa de 3 dormitorios para arrendar en Concepción</li><li>Necesito electricista para instalar tablero en departamento</li><li>Busco notebook usado para diseño, hasta $400.000</li></ul>
    </div>
</div>
