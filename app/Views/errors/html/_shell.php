<?php
/**
 * Carcasa independiente para páginas de error (no consulta la BD para no fallar en cascada).
 * @var string $code @var string $heading @var string $text @var string|null $icon @var string|null $extra (HTML)
 */
$base = function_exists('base_url') ? base_url() : '/';
?>
<!doctype html>
<html lang="es-CL">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= esc($heading) ?> | YoBusco</title>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= $base ?>assets/img/brand/favicon-32.png">
    <link rel="shortcut icon" href="<?= $base ?>favicon.ico">
    <script src="<?= $base ?>assets/js/theme-init.js"></script>
    <link rel="stylesheet" href="<?= $base ?>assets/css/app.css">
    <link rel="stylesheet" href="<?= $base ?>assets/vendor/fontawesome/css/all.min.css">
</head>
<body class="flex min-h-screen items-center justify-center bg-page px-5">
    <main class="hero-glow w-full max-w-lg text-center">
        <a href="<?= $base ?>" class="inline-block" aria-label="YoBusco.cl - inicio">
            <img src="<?= $base ?>assets/img/brand/logo-main.png" alt="YoBusco.cl" width="1000" height="210" class="h-10 w-auto dark:hidden">
            <img src="<?= $base ?>assets/img/brand/logo-main-dark.png" alt="" aria-hidden="true" width="1000" height="210" class="hidden h-10 w-auto dark:block">
        </a>
        <p class="mt-10 text-7xl font-extrabold tracking-tighter text-brand-ink"><?= esc($code) ?></p>
        <h1 class="mt-3 text-2xl font-extrabold tracking-tight"><?= esc($heading) ?></h1>
        <p class="mt-3 text-muted"><?= esc($text) ?></p>
        <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
            <a href="<?= $base ?>" class="btn-primary"><i class="fa-solid fa-house" aria-hidden="true"></i>Ir al inicio</a>
            <a href="<?= $base ?>buscar" class="btn-outline"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>Buscar</a>
        </div>
        <?= $extra ?? '' ?>
    </main>
</body>
</html>
