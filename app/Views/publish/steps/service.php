<?php
/** Paso: servicio (título y modalidad). @var \App\Entities\Listing $listing @var array $serviceForm */
$cfg = platform();
$mod = old('modality', $serviceForm['modality']);
?>
<div class="space-y-6">
    <?= component('input', ['name' => 'title', 'label' => '¿Qué servicio ofreces?', 'value' => old('title', $listing->title), 'required' => true, 'placeholder' => 'Ej: Fotografía de matrimonios y eventos en Concepción', 'hint' => 'Un título claro: qué haces y dónde. Entre ' . $cfg->titleMinLength . ' y ' . $cfg->titleMaxLength . ' caracteres.', 'attrs' => 'maxlength="' . $cfg->titleMaxLength . '"']) ?>
    <fieldset>
        <legend class="label">Modalidad</legend>
        <div class="grid gap-3 sm:grid-cols-3">
            <?php foreach (\App\Services\ListingDetailService::MODALITIES as $k => $label): ?>
                <label class="choice !p-4"><input type="radio" name="modality" value="<?= $k ?>" class="mt-1" <?= checked($k, $mod) ?>><span class="text-sm font-bold"><?= esc($label) ?></span></label>
            <?php endforeach; ?>
        </div>
    </fieldset>
</div>
