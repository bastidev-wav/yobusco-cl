<?php
/** Paso: fotos. @var \App\Entities\Listing $listing @var list<array> $images @var int $maxImages */
$needs = $listing->isProperty() || $listing->type === 'PRODUCT';
?>
<div class="space-y-5">
    <p class="text-sm text-muted"><?= $needs ? 'Agrega al menos una foto: las publicaciones con buenas fotos reciben muchos más contactos.' : 'Las fotos son opcionales, pero ayudan a generar confianza.' ?> Puedes subir hasta <strong><?= (int) $maxImages ?></strong> fotos con tu plan actual.</p>
    <?= component('upload', ['base' => site_url('api/publicar/' . $listing->id . '/imagenes'), 'statusBase' => site_url('api/medios'), 'images' => $images, 'max' => $maxImages, 'role' => 'photo']) ?>
    <?php if ($e = field_error('photos', $errors)): ?><p class="field-error" role="alert"><?= esc($e) ?></p><?php endif; ?>
    <ul class="grid gap-2 rounded-2xl bg-surface-2 p-4 text-sm text-muted sm:grid-cols-2">
        <li class="flex gap-2"><span class="text-success"><?= icon('check') ?></span>Fotos reales, nítidas y con buena luz.</li>
        <li class="flex gap-2"><span class="text-success"><?= icon('check') ?></span>Muestra distintos ángulos y detalles.</li>
        <li class="flex gap-2"><span class="text-danger"><?= icon('xmark') ?></span>Sin imágenes de internet ni de otras publicaciones.</li>
        <li class="flex gap-2"><span class="text-danger"><?= icon('xmark') ?></span>Sin contenido sexual, violento u ofensivo.</li>
    </ul>
</div>
