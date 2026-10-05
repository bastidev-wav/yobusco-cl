<?php
/**
 * Layout del panel de administración. El menú se filtra por permisos (la autorización real
 * se valida en cada ruta con el filtro `permission`).
 *
 * @var \CodeIgniter\View\View $this
 */
$user      = current_user();
$siteName  = (string) setting('site.name', 'YoBusco');
$flash     = flash_messages();
$counts    = [];
try {
    $counts = service('moderation')->stats();
    $counts['verifications'] = db_connect()->table('user_verifications')->whereIn('type', ['identity', 'business'])->where('status', 'pending')->countAllResults();
    $counts['images']        = db_connect()->table('moderation_queue')->where('item_type', 'media')->whereIn('status', ['pending', 'in_review', 'escalated'])->countAllResults();
    $counts['tax_pending']   = db_connect()->table('tax_documents')->where('status', 'pending')->countAllResults();
    $counts['listings']      = db_connect()->table('moderation_queue')->where('item_type', 'listing')->whereIn('status', ['pending', 'in_review', 'escalated'])->countAllResults();
} catch (\Throwable) {
}

// [ruta, ícono, etiqueta, permiso, clave del contador]
$groups = [
    'Resumen' => [['admin', 'gauge-high', 'Panel', 'admin.access', null, true], ['admin/analitica', 'chart-line', 'Analítica', 'analytics.view', null]],
    'Contenido' => [
        ['admin/publicaciones', 'tags', 'Publicaciones', 'listings.manage', null], ['admin/propiedades', 'house', 'Propiedades', 'listings.manage', null],
        ['admin/categorias', 'sitemap', 'Categorías', 'categories.manage', null], ['admin/anuncios', 'rectangle-ad', 'Anuncios', 'ads.manage', null],
    ],
    'Moderación' => [
        ['admin/moderacion', 'shield-halved', 'Cola de moderación', 'listings.moderate', 'listings'], ['admin/imagenes', 'images', 'Imágenes', 'images.moderate', 'images'],
        ['admin/reportes', 'flag', 'Reportes', 'reports.handle', 'reports_open'], ['admin/apelaciones', 'scale-balanced', 'Apelaciones', 'appeals.handle', 'appeals_pending'],
        ['admin/verificaciones', 'badge-check', 'Verificaciones', 'users.edit', 'verifications'],
    ],
    'Personas' => [
        ['admin/usuarios', 'users', 'Usuarios', 'users.view', null], ['admin/profesionales', 'user-tie', 'Profesionales', 'businesses.manage', null], ['admin/empresas', 'building', 'Empresas', 'businesses.manage', null],
    ],
    'Monetización' => [
        ['admin/planes', 'crown', 'Planes', 'plans.manage', null], ['admin/suscripciones', 'rotate', 'Suscripciones', 'subscriptions.manage', null],
        ['admin/pagos', 'receipt', 'Pagos', 'payments.view', null], ['admin/documentos', 'file-invoice', 'Documentos SII', 'billing.manage', 'tax_pending'], ['admin/creditos', 'coins', 'Créditos y promos', 'credits.manage', null],
    ],
    'Sistema' => [['admin/configuracion', 'sliders', 'Configuración', 'settings.manage', null], ['admin/logs', 'clipboard-list', 'Auditoría', 'logs.view', null]],
];
$isActive = static function (string $path, bool $exact = false): bool {
    $cur = trim(uri_string(), '/');

    return $exact ? $cur === $path : ($cur === $path || str_starts_with($cur, $path . '/'));
};
?>
<!doctype html>
<html lang="es-CL" data-theme="system">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <?= yb_csrf_meta() ?>
    <?= seo()->head() ?>
    <meta name="robots" content="noindex,nofollow">
    <?= brand_head() ?>
    <script src="<?= asset('js/theme-init.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
    <link rel="stylesheet" href="<?= asset('vendor/fontawesome/css/all.min.css') ?>">
    <?= brand_css() ?>
    <?= $this->renderSection('head') ?>
</head>
<body class="min-h-screen bg-page" x-data="{ nav: false }" @keydown.escape.window="nav = false">
    <a href="#contenido" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:rounded-lg focus:bg-brand focus:px-4 focus:py-2 focus:font-bold focus:text-on-brand">Saltar al contenido</a>

    <div class="lg:grid lg:grid-cols-[16rem_minmax(0,1fr)]">
        <!-- Fondo móvil -->
        <div x-cloak x-show="nav" x-transition.opacity class="fixed inset-0 z-40 bg-black/50 lg:hidden" @click="nav = false"></div>

        <aside class="fixed inset-y-0 left-0 z-50 w-64 -translate-x-full overflow-y-auto border-r border-line bg-surface p-4 transition-transform lg:sticky lg:top-0 lg:z-auto lg:h-screen lg:translate-x-0" :class="nav ? '!translate-x-0' : ''" aria-label="Menú de administración">
            <div class="mb-5 flex items-center justify-between"><a href="<?= site_url('admin') ?>" class="flex items-center gap-2"><?= component('logo', ['class' => 'h-7 w-auto']) ?><span class="badge-brand">Admin</span></a><button type="button" class="btn-icon lg:hidden" @click="nav = false" aria-label="Cerrar menú"><?= icon('xmark') ?></button></div>
            <nav class="space-y-5">
                <?php foreach ($groups as $group => $items):
                    $visible = array_filter($items, static fn (array $i): bool => service('auth')->can($i[3]));
                    if ($visible === []) { continue; } ?>
                    <div>
                        <p class="px-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-muted"><?= esc($group) ?></p>
                        <?php foreach ($visible as $i):
                            [$path, $ic, $label, , $badgeKey] = $i; $exact = $i[5] ?? false; $active = $isActive($path, $exact); $badge = $badgeKey ? (int) ($counts[$badgeKey] ?? 0) : 0; ?>
                            <a href="<?= site_url($path) ?>" class="side-link <?= $active ? 'is-active' : '' ?>" <?= $active ? 'aria-current="page"' : '' ?>><?= icon($ic, 'w-4 text-center') ?><span class="flex-1"><?= esc($label) ?></span><?php if ($badge > 0): ?><span class="badge-solid"><?= $badge ?></span><?php endif; ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </nav>
        </aside>

        <div class="min-w-0">
            <header class="sticky top-0 z-30 flex h-14 items-center gap-3 border-b border-line bg-page/85 px-4 backdrop-blur-lg sm:px-6">
                <button type="button" class="btn-icon lg:hidden" @click="nav = true" aria-label="Abrir menú"><?= icon('bars') ?></button>
                <p class="truncate text-sm font-bold"><?= esc($pageTitle ?? 'Administración') ?></p>
                <div class="ml-auto flex items-center gap-2">
                    <a href="<?= site_url() ?>" class="btn-ghost btn-sm" target="_blank" rel="noopener" aria-label="Ver el sitio (se abre en otra pestaña)"><?= icon('arrow-up-right-from-square') ?><span class="hidden sm:inline">Ver sitio</span></a>
                    <?= component('theme_toggle') ?>
                    <a href="<?= site_url('cuenta') ?>" class="flex items-center gap-2 rounded-full border border-line py-1 pl-1 pr-3 hover:bg-surface-2" title="Mi cuenta"><?= component('avatar', ['name' => $user?->fullName() ?? '', 'size' => 'xs']) ?><span class="hidden text-xs font-semibold sm:inline"><?= esc($user?->first_name ?? '') ?></span></a>
                </div>
            </header>
            <main id="contenido" class="px-4 py-6 sm:px-6 lg:py-8">
                <?= $this->renderSection('admin') ?>
            </main>
        </div>
    </div>

    <?= component('toast_container', ['flash' => $flash]) ?>
    <script src="<?= asset('js/app.js') ?>" defer></script>
    <script src="<?= asset('js/admin.js') ?>" defer></script>
    <?= $this->renderSection('scripts') ?>
    <script src="<?= asset('vendor/alpine.min.js') ?>" defer></script>
</body>
</html>
