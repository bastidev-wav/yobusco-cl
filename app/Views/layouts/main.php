<?php
/**
 * Layout público principal.
 *
 * @var \CodeIgniter\View\View $this
 */
$user        = current_user();
$siteName    = (string) setting('site.name', 'YoBusco');
$categories  = service('categories')->tree();
$unreadNotes = $user ? service('notifications')->unreadCount($user->id) : 0;
$unreadChat  = $user ? service('chat')->unreadTotal($user->id) : 0;
$me          = $user ? service('users')->publicProfile($user->id) : null;
$isStaff     = $user && service('auth')->can('admin.access');
$flash       = flash_messages();
$bodyClass   = $bodyClass ?? '';
?>
<!doctype html>
<html lang="es-CL" data-theme="system">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <?= yb_csrf_meta() ?>
    <?= map_tiles_meta() ?>

    <?= seo()->head() ?>
    <meta name="theme-color" content="#ff8800">
    <?= brand_head() ?>

    <script src="<?= asset('js/theme-init.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
    <link rel="stylesheet" href="<?= asset('vendor/fontawesome/css/all.min.css') ?>">
    <?= brand_css() ?>
    <?= $this->renderSection('head') ?>
</head>
<body class="flex min-h-screen flex-col <?= esc($bodyClass, 'attr') ?>" x-data>
    <a href="#contenido" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:rounded-lg focus:bg-brand focus:px-4 focus:py-2 focus:font-bold focus:text-on-brand">Saltar al contenido</a>

    <!-- ===== Cabecera ===== -->
    <header class="sticky top-0 z-40 border-b border-line bg-page/85 backdrop-blur-lg" x-data="{ mobileSearch: false }">
        <div class="container-app flex h-16 items-center gap-3">
            <a href="<?= site_url() ?>" class="shrink-0" aria-label="<?= esc($siteName) ?> - inicio"><?= component('logo', ['class' => 'h-8 w-auto sm:h-9']) ?></a>

            <nav class="ml-4 hidden items-center gap-1 lg:flex" aria-label="Principal">
                <a href="<?= site_url('buscar') ?>" class="nav-link <?= nav_active('buscar') ?>"><?= icon('magnifying-glass', 'mr-1.5') ?>Buscar</a>

                <div class="relative" x-data="dropdown" @keydown.escape="close()" @click.outside="close()">
                    <button type="button" class="nav-link inline-flex items-center gap-1.5" @click="toggle()" :aria-expanded="open" aria-haspopup="true">
                        Categorías <?= icon('chevron-down', 'text-[10px]') ?>
                    </button>
                    <div x-cloak x-show="open" x-transition.origin.top class="absolute left-0 top-full mt-2 w-[34rem] rounded-2xl border border-line bg-surface p-3 shadow-pop">
                        <div class="grid grid-cols-2 gap-1">
                            <?php foreach ($categories as $cat): if (! $cat['show_in_home']) { continue; } ?>
                                <a href="<?= esc(site_url($cat['slug'])) ?>" class="flex items-center gap-3 rounded-xl p-2.5 hover:bg-surface-2" @click="close()">
                                    <span class="flex size-9 items-center justify-center rounded-lg bg-brand-soft text-brand-ink"><?= icon($cat['icon']) ?></span>
                                    <span class="min-w-0"><span class="block text-sm font-bold"><?= esc($cat['name']) ?></span><span class="block truncate text-xs text-muted"><?= esc($cat['description']) ?></span></span>
                                </a>
                            <?php endforeach; ?>
                            <a href="<?= site_url('profesionales') ?>" class="flex items-center gap-3 rounded-xl p-2.5 hover:bg-surface-2" @click="close()">
                                <span class="flex size-9 items-center justify-center rounded-lg bg-brand-soft text-brand-ink"><?= icon('user-tie') ?></span>
                                <span><span class="block text-sm font-bold">Profesionales</span><span class="block text-xs text-muted">Encuentra expertos verificados</span></span>
                            </a>
                            <a href="<?= site_url('empresas') ?>" class="flex items-center gap-3 rounded-xl p-2.5 hover:bg-surface-2" @click="close()">
                                <span class="flex size-9 items-center justify-center rounded-lg bg-brand-soft text-brand-ink"><?= icon('building') ?></span>
                                <span><span class="block text-sm font-bold">Empresas</span><span class="block text-xs text-muted">Directorio de negocios</span></span>
                            </a>
                            <a href="<?= site_url('solicitudes') ?>" class="col-span-2 flex items-center gap-3 rounded-xl bg-surface-2 p-2.5 hover:opacity-90" @click="close()">
                                <span class="flex size-9 items-center justify-center rounded-lg bg-brand text-on-brand"><?= icon('magnifying-glass-location') ?></span>
                                <span><span class="block text-sm font-bold">Solicitudes de personas</span><span class="block text-xs text-muted">Mira qué necesitan y envía tu cotización</span></span>
                            </a>
                        </div>
                    </div>
                </div>

                <a href="<?= site_url('propiedades') ?>" class="nav-link <?= nav_active('propiedades') ?>">Propiedades</a>
                <a href="<?= site_url('planes') ?>" class="nav-link <?= nav_active('planes') ?>">Planes</a>
            </nav>

            <div class="ml-auto flex items-center gap-1.5">
                <button type="button" class="btn-icon lg:hidden" @click="mobileSearch = !mobileSearch" aria-label="Buscar"><?= icon('magnifying-glass') ?></button>

                <?= component('theme_toggle') ?>

                <a href="<?= site_url('publicar') ?>" class="btn-primary hidden sm:inline-flex"><?= icon('plus') ?>Publicar</a>

                <?php if ($user): ?>
                    <a href="<?= site_url('cuenta/mensajes') ?>" class="btn-icon relative hidden sm:inline-flex" aria-label="Mensajes">
                        <?= icon('comments') ?>
                        <?php if ($unreadChat > 0): ?><span class="absolute right-1 top-1 flex min-w-4 items-center justify-center rounded-full bg-brand px-1 text-[10px] font-bold text-on-brand"><?= $unreadChat > 9 ? '9+' : $unreadChat ?></span><?php endif; ?>
                    </a>
                    <div class="relative" x-data="notifBell({ count: <?= (int) $unreadNotes ?>, url: '<?= site_url('api/notificaciones/conteo') ?>' })">
                        <a href="<?= site_url('cuenta/notificaciones') ?>" class="btn-icon relative" aria-label="Notificaciones">
                            <?= icon('bell') ?>
                            <span x-cloak x-show="count > 0" x-text="count > 9 ? '9+' : count" class="absolute right-1 top-1 flex min-w-4 items-center justify-center rounded-full bg-brand px-1 text-[10px] font-bold text-on-brand"></span>
                        </a>
                    </div>

                    <div class="relative" x-data="dropdown" @keydown.escape="close()" @click.outside="close()">
                        <button type="button" class="flex items-center gap-2 rounded-xl p-1 hover:bg-surface-2" @click="toggle()" :aria-expanded="open" aria-haspopup="true" aria-label="Menú de cuenta">
                            <?= component('avatar', ['uuid' => $me['avatar_uuid'] ?? null, 'name' => $me['name'] ?? $user->fullName(), 'size' => 'sm']) ?>
                        </button>
                        <div x-cloak x-show="open" x-transition.origin.top.right class="absolute right-0 top-full mt-2 w-64 rounded-2xl border border-line bg-surface p-2 shadow-pop">
                            <div class="px-3 py-2">
                                <p class="truncate text-sm font-bold"><?= esc($user->fullName()) ?></p>
                                <p class="truncate text-xs text-muted"><?= esc($user->email) ?></p>
                            </div>
                            <div class="my-1 border-t border-line"></div>
                            <?php
                            $items = [['cuenta', 'gauge-high', 'Mi panel'], ['cuenta/publicaciones', 'tags', 'Mis publicaciones'], ['cuenta/favoritos', 'heart', 'Favoritos'], ['cuenta/mensajes', 'comments', 'Mensajes'], ['cuenta/cotizaciones', 'file-invoice-dollar', 'Cotizaciones'], ['cuenta/plan', 'crown', 'Plan y créditos'], ['cuenta/configuracion', 'gear', 'Configuración']];
                            foreach ($items as [$path, $ic, $label]): ?>
                                <a href="<?= site_url($path) ?>" class="side-link" @click="close()"><?= icon($ic, 'w-4 text-center') ?><?= $label ?></a>
                            <?php endforeach; ?>
                            <?php if ($isStaff): ?>
                                <div class="my-1 border-t border-line"></div>
                                <a href="<?= site_url('admin') ?>" class="side-link"><?= icon('shield-halved', 'w-4 text-center') ?>Administración</a>
                            <?php endif; ?>
                            <div class="my-1 border-t border-line"></div>
                            <form action="<?= site_url('salir') ?>" method="post"><?= csrf_field() ?>
                                <button type="submit" class="side-link w-full text-left"><?= icon('right-from-bracket', 'w-4 text-center') ?>Cerrar sesión</button>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="<?= site_url('ingresar') ?>" class="btn-ghost hidden sm:inline-flex">Ingresar</a>
                    <a href="<?= site_url('registro') ?>" class="btn-dark hidden md:inline-flex">Crear cuenta</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Búsqueda en móvil -->
        <div x-cloak x-show="mobileSearch" x-transition class="border-t border-line bg-page px-4 py-3 lg:hidden">
            <?= component('search_bar', ['size' => 'sm', 'id' => 'mobile']) ?>
        </div>
    </header>

    <!-- ===== Contenido ===== -->
    <main id="contenido" class="flex-1 pb-24 md:pb-0" tabindex="-1">
        <?= $this->renderSection('content') ?>
    </main>

    <!-- ===== Pie ===== -->
    <footer class="mt-16 border-t border-line bg-surface">
        <div class="container-app grid gap-10 py-12 md:grid-cols-6">
            <div class="md:col-span-2">
                <?= component('logo', ['class' => 'h-9 w-auto']) ?>
                <p class="mt-4 max-w-xs text-sm font-semibold"><?= esc((string) setting('site.tagline')) ?></p>
                <p class="mt-2 max-w-xs text-sm text-muted"><?= esc((string) setting('site.proposition')) ?></p>
                <div class="mt-5 flex gap-2">
                    <?php foreach (['facebook' => 'facebook-f', 'instagram' => 'instagram', 'x' => 'x-twitter', 'youtube' => 'youtube', 'linkedin' => 'linkedin-in', 'tiktok' => 'tiktok'] as $net => $fa):
                        $url = (string) setting('social.' . $net, ''); if ($url === '') { continue; } ?>
                        <a href="<?= esc($url, 'attr') ?>" class="btn-icon border border-line" rel="noopener noreferrer me" target="_blank" aria-label="<?= esc(ucfirst($net)) ?>"><i class="fa-brands fa-<?= $fa ?>" aria-hidden="true"></i></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <h2 class="mb-3 text-sm font-bold">Explorar</h2>
                <ul class="space-y-0.5 text-sm text-muted">
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('productos') ?>">Productos</a></li>
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('servicios') ?>">Servicios</a></li>
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('propiedades') ?>">Propiedades</a></li>
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('trabajos') ?>">Trabajo</a></li>
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('vehiculos') ?>">Vehículos</a></li>
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('profesionales') ?>">Profesionales</a></li>
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('empresas') ?>">Empresas</a></li>
                </ul>
            </div>
            <div>
                <h2 class="mb-3 text-sm font-bold">Publicar</h2>
                <ul class="space-y-0.5 text-sm text-muted">
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('publicar') ?>">Publicar un aviso</a></li>
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('publicar') ?>?tipo=REQUEST">Estoy buscando…</a></li>
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('solicitudes') ?>">Solicitudes de personas</a></li>
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('planes') ?>">Planes y precios</a></li>
                </ul>
            </div>
            <div>
                <h2 class="mb-3 text-sm font-bold">Confianza</h2>
                <ul class="space-y-0.5 text-sm text-muted">
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('politicas-publicacion') ?>">Políticas de publicación</a></li>
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('politicas-moderacion') ?>">Políticas de moderación</a></li>
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('privacidad') ?>">Privacidad</a></li>
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('cookies') ?>">Cookies</a></li>
                    <li><a class="inline-block py-1.5 hover:text-fg" href="<?= site_url('terminos') ?>">Términos y condiciones</a></li>
                </ul>
            </div>
            <div>
                <h2 class="mb-3 text-sm font-bold">Ayuda</h2>
                <p class="text-sm text-muted">¿Dudas o algo no funciona?</p>
                <a class="mt-1 inline-flex items-center gap-2 py-1.5 text-sm font-semibold text-brand-ink hover:underline" href="mailto:<?= esc((string) setting('site.contact_email'), 'attr') ?>"><?= icon('envelope') ?><?= esc((string) setting('site.contact_email')) ?></a>
            </div>
        </div>
        <div class="border-t border-line">
            <div class="container-app flex flex-col items-center justify-between gap-2 py-5 text-xs text-muted sm:flex-row">
                <p>&copy; <?= date('Y') ?> <?= esc($siteName) ?> · Hecho en Chile</p>
                <p class="inline-flex items-center gap-1.5"><?= icon('shield-halved') ?> Nunca envíes dinero antes de verificar el producto o servicio.</p>
            </div>
        </div>
    </footer>

    <!-- ===== Navegación inferior (móvil) ===== -->
    <nav class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-surface/95 backdrop-blur md:hidden pb-safe" aria-label="Navegación móvil">
        <ul class="grid grid-cols-5 items-end text-[11px] font-semibold">
            <?php
            $tabs = [
                ['', 'house', 'Inicio', false], ['buscar', 'magnifying-glass', 'Buscar', false], ['publicar', 'plus', 'Publicar', true],
                ['cuenta/mensajes', 'comments', 'Mensajes', false], [$user ? 'cuenta' : 'ingresar', 'user', $user ? 'Perfil' : 'Ingresar', false],
            ];
            foreach ($tabs as [$path, $ic, $label, $primary]):
                $active = nav_active($path === '' ? '' : $path, 'text-brand-ink') !== '' && ($path !== '' || trim(uri_string(), '/') === ''); ?>
                <li>
                    <a href="<?= site_url($path) ?>" class="relative flex flex-col items-center gap-0.5 py-2 <?= $active ? 'text-brand-ink' : 'text-muted' ?>" <?= $active ? 'aria-current="page"' : '' ?>>
                        <?php if ($primary): ?>
                            <span class="-mt-5 flex size-12 items-center justify-center rounded-full bg-brand text-lg text-on-brand shadow-pop"><?= icon($ic) ?></span>
                        <?php else: ?>
                            <span class="text-lg"><?= icon($ic) ?></span>
                        <?php endif; ?>
                        <span><?= $label ?></span>
                        <?php if ($path === 'cuenta/mensajes' && $unreadChat > 0): ?><span class="absolute right-[28%] top-1 size-2.5 rounded-full bg-brand"></span><?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </nav>

    <?= component('toast_container', ['flash' => $flash]) ?>
    <?= component('cookie_banner') ?>

    <script src="<?= asset('js/app.js') ?>" defer></script>
    <script src="<?= asset('js/search.js') ?>" defer></script>
    <?= $this->renderSection('scripts') ?>
    <script src="<?= asset('vendor/alpine.min.js') ?>" defer></script>
</body>
</html>
