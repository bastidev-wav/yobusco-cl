<?php /** Aviso de seguridad contra estafas. @var string|null $text @var string|null $class */ ?>
<div class="flex items-start gap-3 rounded-2xl border border-warning/30 bg-warning-soft p-4 text-sm <?= esc($class ?? '', 'attr') ?>" role="note">
    <span class="mt-0.5 text-warning"><?= icon('triangle-exclamation') ?></span>
    <p><strong>Compra y contrata con tranquilidad.</strong> <?= esc($text ?? config('Moderation')->safetyWarning) ?> Usa siempre el chat de YoBusco y desconfía de precios demasiado bajos.</p>
</div>
