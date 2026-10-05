<?php
/**
 * Mapa estático de una ubicación PÚBLICA (aproximada). Requiere cargar leaflet y map.js en la página (sección scripts).
 * @var float|null $lat @var float|null $lng @var string $precision exact|approximate|commune @var string|null $label @var string|null $height
 */
if (($lat ?? null) === null || ($lng ?? null) === null) {
    return;
}
$precision = $precision ?? 'approximate';
?>
<div class="overflow-hidden rounded-2xl border border-line">
    <div x-data="staticMap({ lat: <?= (float) $lat ?>, lng: <?= (float) $lng ?>, precision: '<?= esc($precision, 'js') ?>', label: <?= json_attr((string) ($label ?? '')) ?>, radius: <?= (int) platform()->approxRadiusMeters ?> })">
        <div x-ref="map" class="<?= esc($height ?? 'h-64', 'attr') ?> w-full bg-surface-2" role="img" aria-label="Mapa de la zona de la publicación"></div>
    </div>
</div>
<?php if ($precision !== 'exact'): ?>
    <p class="mt-2 flex items-center gap-1.5 text-xs text-muted"><?= icon('shield-halved') ?>Mostramos una zona aproximada para proteger la privacidad del propietario.</p>
<?php endif; ?>
