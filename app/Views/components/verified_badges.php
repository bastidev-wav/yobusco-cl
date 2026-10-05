<?php
/**
 * Insignias de verificación. @var array{email?: bool, phone?: bool, identity?: bool, business?: bool} $badges @var bool|null $compact
 */
$badges  = $badges ?? [];
$compact = $compact ?? false;
$defs    = ['identity' => ['Identidad verificada', 'shield-check', 'success'], 'business' => ['Empresa verificada', 'building-circle-check', 'success'], 'phone' => ['Teléfono verificado', 'phone', 'info'], 'email' => ['Correo verificado', 'envelope-circle-check', 'neutral']];
?>
<span class="inline-flex flex-wrap items-center gap-1.5">
    <?php foreach ($defs as $key => [$label, $ic, $tone]): if (empty($badges[$key])) { continue; } ?>
        <?php if ($compact): ?>
            <span class="text-<?= $tone === 'success' ? 'success' : ($tone === 'info' ? 'info' : 'muted') ?>" title="<?= esc($label, 'attr') ?>"><?= icon($ic) ?><span class="sr-only"><?= esc($label) ?></span></span>
        <?php else: ?>
            <span class="badge-<?= $tone ?>"><?= icon($ic, 'text-[0.7em]') ?><?= esc($label) ?></span>
        <?php endif; ?>
    <?php endforeach; ?>
</span>
