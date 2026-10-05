<?php
/** Resumen de errores de formulario. @var array<string,string>|null $errors */
$errors = $errors ?? (session('errors') ?? []);
if (empty($errors)) {
    return;
}
?>
<div class="mb-5 rounded-2xl border border-danger/30 bg-danger-soft p-4 text-sm" role="alert">
    <p class="mb-1 flex items-center gap-2 font-bold text-danger"><?= icon('circle-exclamation') ?>Revisa estos puntos</p>
    <ul class="list-disc space-y-0.5 pl-5">
        <?php foreach ($errors as $e): ?><li><?= esc(is_array($e) ? implode(' ', $e) : $e) ?></li><?php endforeach; ?>
    </ul>
</div>
