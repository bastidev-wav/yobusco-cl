<?php
/**
 * Logo de YoBusco.cl en PNG con transparencia, con variante para modo claro y oscuro.
 *
 * Se renderizan las dos imágenes y CSS muestra la que corresponde al tema activo (clase `.dark` en <html>),
 * de modo que el cambio de tema no parpadea ni requiere JavaScript.
 *
 * @var string|null $variant 'main' (sin lema, por defecto: cabeceras) | 'full' (con el lema "Busca. Publica. Encuentra.")
 * @var string|null $class   clases de la imagen (por defecto h-9 w-auto: la altura define el tamaño)
 */
$variant = ($variant ?? 'main') === 'full' ? 'full' : 'main';
$class   = trim((string) ($class ?? 'h-9 w-auto'));
$files   = $variant === 'full' ? ['logo.png', 'logo-dark.png', 1400, 302] : ['logo-main.png', 'logo-main-dark.png', 1000, 210];
$custom  = trim((string) setting('site.logo_url', ''));   // el administrador puede reemplazar el logo (un solo archivo)
$alt     = (string) setting('site.name', 'YoBusco') . '.cl';

$light = $custom !== '' ? $custom : asset('img/brand/' . $files[0]);
$dark  = $custom !== '' ? $custom : asset('img/brand/' . $files[1]);
?>
<?php if ($custom !== '' || $light === $dark): ?>
    <img src="<?= esc($light) ?>" alt="<?= esc($alt) ?>" width="<?= $files[2] ?>" height="<?= $files[3] ?>" class="<?= esc($class) ?>" decoding="async">
<?php else: ?>
    <img src="<?= esc($light) ?>" alt="<?= esc($alt) ?>" width="<?= $files[2] ?>" height="<?= $files[3] ?>" class="<?= esc($class) ?> dark:hidden" decoding="async">
    <img src="<?= esc($dark) ?>" alt="" aria-hidden="true" width="<?= $files[2] ?>" height="<?= $files[3] ?>" class="<?= esc($class) ?> hidden dark:block" decoding="async">
<?php endif; ?>
