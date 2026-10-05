<?php
/**
 * Paso: descripción. En propiedades incluye el título; en servicios, qué incluye/experiencia/certificaciones;
 * en solicitudes, solo el detalle de lo que se necesita.
 * @var \App\Entities\Listing $listing @var \App\Enums\ListingType $type @var array $serviceForm
 */
$cfg = platform();
$sf  = $serviceForm;
?>
<div class="space-y-6">
    <?php if ($type->isProperty()): ?>
        <?= component('input', ['name' => 'title', 'label' => 'Título', 'value' => old('title', $listing->title), 'required' => true, 'placeholder' => 'Ej: Amplia casa de 3 dormitorios cerca del metro', 'hint' => 'Destaca lo mejor: tipo, dormitorios y ubicación.', 'attrs' => 'maxlength="' . $cfg->titleMaxLength . '"']) ?>
    <?php endif; ?>

    <?= component('textarea', [
        'name' => 'description', 'label' => $type->isRequest() ? 'Cuéntanos con más detalle qué necesitas' : 'Descripción', 'value' => old('description', $listing->description), 'required' => true, 'max' => $cfg->descriptionMaxLength, 'rows' => 8,
        'hint' => $type->isRequest() ? 'Mientras más claro seas, mejores serán las cotizaciones que recibas.' : 'No incluyas teléfonos ni correos: ocultamos esos datos y te contactan por el chat.',
    ]) ?>

    <?php if ($type === \App\Enums\ListingType::SERVICE): ?>
        <fieldset class="space-y-5 rounded-2xl border border-line p-5" x-data="lineList({ lines: <?= json_attr(array_values(array_filter(preg_split('/\r\n|\r|\n/', (string) old('certifications', $sf['certifications']))))) ?>, max: 10 })">
            <legend class="px-2 text-sm font-bold">Datos del profesional</legend>
            <?= component('textarea', ['name' => 'includes', 'label' => 'Qué incluye tu servicio', 'value' => old('includes', $sf['includes']), 'max' => 1000, 'rows' => 3, 'placeholder' => 'Ej: Sesión de 3 horas, edición de 40 fotos, entrega en galería online…']) ?>
            <div class="grid gap-4 sm:grid-cols-2">
                <?= component('input', ['name' => 'experience_years', 'label' => 'Años de experiencia', 'type' => 'number', 'value' => old('experience_years', $sf['experience_years']), 'attrs' => 'min="0" max="70"']) ?>
                <?= component('input', ['name' => 'response_time', 'label' => 'Tiempo de respuesta', 'value' => old('response_time', $sf['response_time']), 'placeholder' => 'Ej: Respondo en menos de 2 horas']) ?>
            </div>
            <div>
                <p class="label">Certificaciones (opcional)</p>
                <div class="space-y-2"><template x-for="(l, i) in lines" :key="i"><div class="flex gap-2"><input type="text" class="input" x-model="lines[i]" maxlength="120" placeholder="Ej: Técnico en electricidad SEC clase B"><button type="button" class="btn-icon shrink-0" @click="remove(i)" aria-label="Quitar"><?= icon('trash') ?></button></div></template></div>
                <button type="button" class="btn-ghost btn-sm mt-2" @click="add()" x-show="lines.length < max"><?= icon('plus') ?>Agregar otra</button>
                <input type="hidden" name="certifications" :value="joined">
            </div>
        </fieldset>
    <?php endif; ?>

    <?= component('input', ['name' => 'tags', 'label' => 'Etiquetas (opcional)', 'value' => old('tags', implode(', ', $listing->tags ?? [])), 'hint' => 'Separadas por coma. Máximo ' . $cfg->maxTags . '.']) ?>
</div>
