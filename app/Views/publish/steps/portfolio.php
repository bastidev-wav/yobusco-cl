<?php /** Paso: portafolio (servicios). @var \App\Entities\Listing $listing @var list<array> $images @var int $maxImages */ ?>
<div class="space-y-5">
    <p class="text-sm text-muted">Muestra trabajos anteriores: es lo que más convence a quien busca contratar. Hasta <strong><?= (int) $maxImages ?></strong> imágenes con tu plan. El portafolio es opcional.</p>
    <?= component('upload', ['base' => site_url('api/publicar/' . $listing->id . '/imagenes'), 'statusBase' => site_url('api/medios'), 'images' => $images, 'max' => $maxImages, 'role' => 'portfolio']) ?>
</div>
