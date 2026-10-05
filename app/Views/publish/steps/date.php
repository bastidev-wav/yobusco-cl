<?php /** Paso: fecha requerida. @var array $requestForm */
$rf = $requestForm;
?>
<div class="space-y-6">
    <input type="hidden" name="_step_date" value="1">
    <?= component('input', ['name' => 'needed_by', 'label' => '¿Para cuándo lo necesitas?', 'type' => 'date', 'value' => old('needed_by', $rf['needed_by']), 'attrs' => 'min="' . date('Y-m-d') . '"', 'hint' => 'Déjalo vacío si no hay una fecha definida.']) ?>
    <label class="flex items-center gap-2.5 rounded-xl border border-line p-4 text-sm"><input type="checkbox" name="date_flexible" value="1" <?= old('date_flexible', $rf['date_flexible']) ? 'checked' : '' ?>>La fecha es flexible</label>
</div>
