<?php /** Paso: disponibilidad del servicio. @var array $serviceForm */
$sf   = $serviceForm;
$days = (array) (old('availability_days') ?? $sf['availability_days']);
?>
<div class="space-y-6">
    <input type="hidden" name="_step_availability" value="1">
    <fieldset>
        <legend class="label">Días en que atiendes</legend>
        <div class="flex flex-wrap gap-2">
            <?php foreach (\App\Services\ListingDetailService::WEEKDAYS as $k => $label): ?>
                <label class="chip has-[:checked]:!border-brand has-[:checked]:!bg-brand-soft has-[:checked]:font-bold"><input type="checkbox" name="availability_days[]" value="<?= $k ?>" class="sr-only" <?= in_array($k, $days, true) ? 'checked' : '' ?>><?= esc($label) ?></label>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <div class="grid gap-4 sm:grid-cols-2">
        <?= component('input', ['name' => 'availability_from', 'label' => 'Desde', 'type' => 'time', 'value' => old('availability_from', $sf['availability_from'])]) ?>
        <?= component('input', ['name' => 'availability_to', 'label' => 'Hasta', 'type' => 'time', 'value' => old('availability_to', $sf['availability_to'])]) ?>
    </div>
    <?= component('input', ['name' => 'availability_text', 'label' => 'Comentario de disponibilidad (opcional)', 'value' => old('availability_text', $sf['availability_text']), 'placeholder' => 'Ej: Fines de semana según agenda, con 2 semanas de anticipación']) ?>
</div>
