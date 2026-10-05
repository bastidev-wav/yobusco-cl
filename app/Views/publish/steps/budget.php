<?php /** Paso: presupuesto (solicitud). @var array $requestForm */
$rf = $requestForm;
?>
<div class="space-y-6" x-data="{ cur: '<?= esc(old('budget_currency', $rf['budget_currency']), 'js') ?>' }">
    <p class="text-sm text-muted">Indica cuánto piensas pagar. Es opcional, pero ayuda a recibir cotizaciones realistas.</p>
    <div class="grid gap-4 sm:grid-cols-3">
        <?= component('input', ['name' => 'budget_min', 'label' => 'Presupuesto mínimo', 'value' => old('budget_min', $rf['budget_min']), 'attrs' => 'inputmode="decimal"', 'placeholder' => '0']) ?>
        <?= component('input', ['name' => 'budget_max', 'label' => 'Presupuesto máximo', 'value' => old('budget_max', $rf['budget_max']), 'attrs' => 'inputmode="decimal"', 'placeholder' => '0']) ?>
        <?= component('select', ['name' => 'budget_currency', 'label' => 'Moneda', 'options' => ['CLP' => 'Pesos (CLP)', 'UF' => 'UF', 'USD' => 'Dólares (USD)'], 'value' => old('budget_currency', $rf['budget_currency']), 'attrs' => 'x-model="cur"']) ?>
    </div>
    <p class="hint"><?= icon('circle-info') ?> Puedes dejar solo el máximo. En UF puedes usar decimales (ej: 3.500,5).</p>
</div>
