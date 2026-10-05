<?php
/**
 * Insignia. @var string $label @var string $tone neutral|brand|solid|success|warning|danger|info @var string|null $icon
 */
$tone = $tone ?? 'neutral';
?>
<span class="badge-<?= esc($tone, 'attr') ?>"><?php if (! empty($icon)): ?><?= icon($icon, 'text-[0.7em]') ?><?php endif; ?><?= esc($label) ?></span>
