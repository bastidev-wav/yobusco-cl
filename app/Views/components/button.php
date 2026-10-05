<?php
/**
 * Botón o enlace con estilo de botón.
 * @var string $label @var string|null $href @var string $variant primary|dark|outline|ghost|danger|soft @var string $size sm|md|lg
 * @var string|null $icon @var string $type button|submit @var array<string,string>|null $attrs @var bool|null $full @var string|null $class
 */
$variant = $variant ?? 'primary';
$size    = $size ?? 'md';
$cls     = 'btn-' . $variant . ($size === 'lg' ? ' btn-lg' : ($size === 'sm' ? ' btn-sm' : '')) . (! empty($full) ? ' w-full' : '') . (! empty($class) ? ' ' . $class : '');
$attrHtml = '';
foreach ((array) ($attrs ?? []) as $k => $v) {
    $attrHtml .= ' ' . esc((string) $k, 'attr') . '="' . esc((string) $v, 'attr') . '"';
}
?>
<?php if (! empty($href)): ?>
    <a href="<?= esc($href, 'attr') ?>" class="<?= $cls ?>"<?= $attrHtml ?>><?php if (! empty($icon)): ?><?= icon($icon) ?><?php endif; ?><?= esc($label) ?></a>
<?php else: ?>
    <button type="<?= esc($type ?? 'button', 'attr') ?>" class="<?= $cls ?>"<?= $attrHtml ?>><?php if (! empty($icon)): ?><?= icon($icon) ?><?php endif; ?><?= esc($label) ?></button>
<?php endif; ?>
