<!doctype html>
<html lang="es-CL" data-theme="system">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <?= yb_csrf_meta() ?>
    <?php service('seo')->set(['noindex' => true]); ?>
    <?= seo()->head() ?>
    <?= brand_head() ?>
    <script src="<?= asset('js/theme-init.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
    <link rel="stylesheet" href="<?= asset('vendor/fontawesome/css/all.min.css') ?>">
    <?= brand_css() ?>
</head>
<body class="min-h-screen bg-page" x-data>
    <div class="grid min-h-screen lg:grid-cols-[1fr_32rem]">
        <!-- Panel de marca (escritorio) -->
        <aside class="hero-glow relative hidden overflow-hidden border-r border-line bg-surface-2 p-12 lg:flex lg:flex-col lg:justify-between">
            <a href="<?= site_url() ?>" aria-label="YoBusco.cl - inicio"><?= component('logo', ['variant' => 'full', 'class' => 'h-20 w-auto']) ?></a>
            <div>
                <h2 class="text-balance text-4xl font-extrabold leading-tight tracking-tight xl:text-5xl"><?= esc((string) setting('site.tagline')) ?></h2>
                <p class="mt-4 max-w-md text-lg text-muted"><?= esc((string) setting('site.proposition')) ?></p>
                <ul class="mt-8 space-y-3 text-sm">
                    <?php foreach ([['shield-halved', 'Moderación activa contra estafas'], ['user-lock', 'Tus datos personales, siempre privados'], ['file-invoice-dollar', 'Cotizaciones y reputación verificable']] as [$ic, $t]): ?>
                        <li class="flex items-center gap-3"><span class="flex size-9 items-center justify-center rounded-xl bg-brand-soft text-brand-ink"><?= icon($ic) ?></span><?= esc($t) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <p class="text-xs text-muted">&copy; <?= date('Y') ?> <?= esc((string) setting('site.name')) ?> · Hecho en Chile</p>
        </aside>

        <!-- Formulario -->
        <main class="flex flex-col px-5 py-6 sm:px-10">
            <div class="flex items-center justify-between lg:justify-end">
                <a href="<?= site_url() ?>" class="lg:hidden" aria-label="YoBusco.cl - inicio"><?= component('logo', ['class' => 'h-8 w-auto']) ?></a>
                <?= component('theme_toggle') ?>
            </div>
            <div class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center py-8">
                <?= $this->renderSection('content') ?>
            </div>
            <p class="text-center text-xs text-muted">
                <a class="hover:underline" href="<?= site_url('terminos') ?>">Términos</a> · <a class="hover:underline" href="<?= site_url('privacidad') ?>">Privacidad</a> · <a class="hover:underline" href="<?= site_url('cookies') ?>">Cookies</a>
            </p>
        </main>
    </div>

    <?= component('toast_container', ['flash' => flash_messages()]) ?>
    <script src="<?= asset('js/app.js') ?>" defer></script>
    <script src="<?= asset('vendor/alpine.min.js') ?>" defer></script>
</body>
</html>
