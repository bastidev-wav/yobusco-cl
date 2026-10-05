<?php /** Paso: urgencia. @var array $requestForm */
$cur = old('urgency', $requestForm['urgency']);
$icons = ['low' => 'mug-hot', 'normal' => 'clock', 'high' => 'forward', 'urgent' => 'bolt'];
$desc  = ['low' => 'Puedo esperar el tiempo que haga falta.', 'normal' => 'En un plazo razonable.', 'high' => 'Lo antes posible.', 'urgent' => 'Es para hoy o mañana.'];
?>
<div class="grid gap-3 sm:grid-cols-2">
    <?php foreach (\App\Services\ListingDetailService::URGENCY as $k => $label): ?>
        <label class="choice !p-5"><input type="radio" name="urgency" value="<?= $k ?>" class="mt-1" <?= checked($k, $cur) ?>><span class="flex items-start gap-3"><span class="mt-0.5 text-xl text-brand-ink"><?= icon($icons[$k]) ?></span><span><span class="block font-bold"><?= esc($label) ?></span><span class="text-sm text-muted"><?= esc($desc[$k]) ?></span></span></span></label>
    <?php endforeach; ?>
</div>
<?php if ($e = field_error('urgency', $errors)): ?><p class="field-error"><?= esc($e) ?></p><?php endif; ?>
