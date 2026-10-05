<?php

use CodeIgniter\Router\RouteCollection;

/**
 * Rutas de YoBusco. Auto-routing desactivado: solo existe lo que se declara aquí.
 * Cada grupo aplica los filtros de autenticación/autorización correspondientes
 * (la autorización real vive en los filtros y en los servicios, no en la interfaz).
 *
 * @var RouteCollection $routes
 */

// ---------------------------------------------------------------------------
// Público
// ---------------------------------------------------------------------------
$routes->get('/', 'Home::index');

$routes->get('buscar', 'Search::index');
$routes->get('api/sugerencias', 'Search::suggest', ['filter' => 'throttle:60,60']);
$routes->get('api/health', 'Health::index', ['filter' => 'throttle:120,60']);

// Secciones por categoría (administrables desde BD) y sus subcategorías: /servicios/fotografia
$routes->get('(productos|servicios|trabajos|vehiculos|negocios|otros)', 'Catalog::section/$1');
$routes->get('(productos|servicios|trabajos|vehiculos|negocios|otros)/(:segment)', 'Catalog::section/$1/$2');

// Propiedades
$routes->get('propiedades', 'Properties::index');
$routes->get('propiedades/solicitudes', 'Properties::requests');
$routes->get('propiedades/(venta|arriendo)', 'Properties::operation/$1');
$routes->get('propiedades/(venta|arriendo)/(:segment)', 'Properties::operation/$1/$2');

$routes->get('solicitudes', 'Requests::index');
$routes->get('publicacion/(:segment)', 'Listings::show/$1');

$routes->get('profesionales', 'Professionals::index');
$routes->get('profesionales/(:segment)', 'Professionals::show/$1');
$routes->get('empresas', 'Businesses::index');
$routes->get('empresas/(:segment)', 'Businesses::show/$1');
$routes->get('perfil/(:segment)', 'Profiles::show/$1');

$routes->get('planes', 'Plans::index');

// Legales y confianza
$routes->get('terminos', 'Pages::terms');
$routes->get('privacidad', 'Pages::privacy');
$routes->get('cookies', 'Pages::cookies');
$routes->get('politicas-publicacion', 'Pages::publishingPolicy');
$routes->get('politicas-moderacion', 'Pages::moderationPolicy');
$routes->post('cookies/consentimiento', 'Consent::save', ['filter' => 'throttle:20,60']);

// SEO
$routes->get('sitemap.xml', 'Seo::index');
$routes->get('sitemap-paginas.xml', 'Seo::pages');
$routes->get('sitemap-publicaciones-(:num).xml', 'Seo::listings/$1');
$routes->get('robots.txt', 'Seo::robots');

// Medios (control de acceso + caché) y publicidad
$routes->get('media/(:segment)/(:segment)', 'Media::show/$1/$2');
$routes->get('ads/(:num)/ir', 'Ads::click/$1', ['filter' => 'throttle:30,60']);

// Pagos: webhook del proveedor (sin CSRF; se valida con el proveedor), retorno del navegador, resultado y sandbox (solo desarrollo).
// El retorno lo invoca el PROVEEDOR (a veces por POST, desde otro sitio): no usa sesión ni CSRF; confirma con el proveedor y redirige
// al resultado, que sí es una página con sesión.
$routes->post('pagos/webhook/(:segment)', 'Payments::webhook/$1');
$routes->match(['get', 'post'], 'pagos/retorno/(:segment)', 'Payments::back/$1', ['filter' => 'throttle:60,60']);
$routes->get('pagos/resultado/(:segment)', 'Payments::result/$1', ['filter' => 'auth']);
$routes->get('pagos/ir/(:segment)', 'Payments::redirectForm/$1', ['filter' => 'auth']);
$routes->get('pagos/sandbox/(:segment)', 'Payments::sandbox/$1', ['filter' => 'auth']);
$routes->post('pagos/sandbox/(:segment)', 'Payments::sandboxResolve/$1', ['filter' => 'auth']);

// ---------------------------------------------------------------------------
// Autenticación
// ---------------------------------------------------------------------------
$routes->group('', ['namespace' => 'App\Controllers\Auth'], static function ($routes): void {
    $routes->get('ingresar', 'Login::form', ['filter' => 'guest']);
    $routes->post('ingresar', 'Login::attempt', ['filter' => ['guest', 'throttle:20,60', 'honeypot']]);
    $routes->get('ingresar/verificacion', 'Mfa::form', ['filter' => 'guest']);
    $routes->post('ingresar/verificacion', 'Mfa::verify', ['filter' => ['guest', 'throttle:20,60']]);
    $routes->post('ingresar/verificacion/cancelar', 'Mfa::cancel', ['filter' => 'guest']);
    $routes->post('salir', 'Login::logout', ['filter' => 'auth']);

    $routes->get('registro', 'Register::form', ['filter' => 'guest']);
    $routes->post('registro', 'Register::create', ['filter' => ['guest', 'throttle:10,60', 'honeypot']]);

    $routes->get('recuperar', 'Password::forgotForm', ['filter' => 'guest']);
    $routes->post('recuperar', 'Password::forgot', ['filter' => ['guest', 'throttle:6,60', 'honeypot']]);
    $routes->get('recuperar/(:segment)', 'Password::resetForm/$1', ['filter' => 'guest']);
    $routes->post('recuperar/(:segment)', 'Password::reset/$1', ['filter' => ['guest', 'throttle:10,60']]);

    $routes->get('verificar-email/(:segment)', 'Verification::email/$1', ['filter' => 'throttle:30,60']);
    $routes->post('verificar-email/reenviar', 'Verification::resendEmail', ['filter' => ['auth', 'throttle:5,60']]);

    // Login social (proveedores: google, facebook). La URI de retorno de cada uno es /auth/{proveedor}/callback.
    $routes->get('auth/(google|facebook)', 'Social::redirect/$1', ['filter' => 'throttle:30,60']);
    $routes->get('auth/(google|facebook)/callback', 'Social::callback/$1', ['filter' => 'throttle:30,60']);
});

// ---------------------------------------------------------------------------
// Publicar (asistente)
// ---------------------------------------------------------------------------
$routes->group('publicar', ['namespace' => 'App\Controllers\Publish', 'filter' => 'auth'], static function ($routes): void {
    $routes->get('', 'Wizard::start');
    $routes->post('', 'Wizard::create', ['filter' => 'throttle:30,60']);
    $routes->get('(:num)', 'Wizard::resume/$1');
    $routes->get('(:num)/paso/(:segment)', 'Wizard::step/$1/$2');
    $routes->post('(:num)/paso/(:segment)', 'Wizard::save/$1/$2');
    $routes->post('(:num)/publicar', 'Wizard::publish/$1', ['filter' => 'throttle:20,60']);
    $routes->get('(:num)/resultado', 'Wizard::result/$1');
});

// Imágenes del asistente (JSON)
$routes->group('api/publicar', ['namespace' => 'App\Controllers\Publish', 'filter' => 'auth'], static function ($routes): void {
    $routes->post('(:num)/imagenes', 'Images::upload/$1', ['filter' => 'throttle:60,60']);
    $routes->post('(:num)/imagenes/orden', 'Images::order/$1');
    $routes->post('(:num)/imagenes/(:num)/principal', 'Images::primary/$1/$2');
    $routes->post('(:num)/imagenes/(:num)/eliminar', 'Images::delete/$1/$2');
});

// ---------------------------------------------------------------------------
// API JSON (usuario autenticado)
// ---------------------------------------------------------------------------
$routes->group('api', ['namespace' => 'App\Controllers\Api'], static function ($routes): void {
    $routes->get('comunas', 'Geo::communes', ['filter' => 'throttle:60,60']);
    $routes->get('medios/(:segment)/estado', 'Media::status/$1', ['filter' => 'auth']);
    $routes->get('notificaciones/conteo', 'Notifications::count', ['filter' => ['auth', 'throttle:60,60']]);
    $routes->post('favoritos/(:num)', 'Favorites::toggle/$1', ['filter' => ['auth', 'throttle:60,60']]);
    $routes->post('reportar', 'Reports::create', ['filter' => ['auth', 'throttle:10,60']]);
    $routes->post('ia/mejorar-publicacion', 'Assistant::improveListing', ['filter' => ['auth', 'throttle:10,60']]);
    $routes->post('ia/redactar-cotizacion', 'Assistant::draftQuote', ['filter' => ['auth', 'throttle:10,60']]);

    $routes->get('chat/token', 'Chat::token', ['filter' => ['auth', 'throttle:30,60']]);
    $routes->get('chat/(:num)/mensajes', 'Chat::messages/$1', ['filter' => ['auth', 'throttle:120,60']]);
    $routes->post('chat/(:num)/enviar', 'Chat::send/$1', ['filter' => ['auth', 'throttle:60,60']]);
    $routes->post('chat/(:num)/archivo', 'Chat::upload/$1', ['filter' => ['auth', 'throttle:20,60']]);
    $routes->post('chat/(:num)/bloquear', 'Chat::block/$1', ['filter' => ['auth', 'throttle:20,60']]);
});

// ---------------------------------------------------------------------------
// Cuenta del usuario
// ---------------------------------------------------------------------------
$routes->group('cuenta', ['namespace' => 'App\Controllers\Account', 'filter' => 'auth'], static function ($routes): void {
    $routes->get('', 'Dashboard::index');

    // Publicaciones y solicitudes
    $routes->get('publicaciones', 'Listings::index');
    $routes->post('publicaciones/(:num)/(pausar|reanudar|cerrar|renovar|eliminar)', 'Listings::action/$1/$2');
    $routes->get('publicaciones/(:num)/estadisticas', 'Listings::stats/$1');
    $routes->get('publicaciones/(:num)/destacar', 'Promotions::form/$1');
    $routes->post('publicaciones/(:num)/destacar', 'Promotions::buy/$1');
    $routes->get('solicitudes', 'Requests::index');
    $routes->get('solicitudes/(:num)/cotizaciones', 'Quotes::forRequest/$1');
    $routes->get('solicitudes/(:num)/coincidencias', 'Requests::matches/$1');

    // Cotizaciones
    $routes->get('cotizaciones', 'Quotes::sent');
    $routes->post('cotizaciones/(:num)/(aceptar|rechazar|guardar|retirar)', 'Quotes::action/$1/$2', ['filter' => 'throttle:30,60']);

    // Favoritos, mensajes y notificaciones
    $routes->get('favoritos', 'Favorites::index');
    $routes->get('mensajes', 'Messages::index');
    $routes->get('mensajes/(:num)', 'Messages::show/$1');
    $routes->post('mensajes/iniciar', 'Messages::start', ['filter' => 'throttle:20,60']);
    $routes->post('mensajes/(:num)/archivar', 'Messages::archive/$1');
    $routes->get('notificaciones', 'Notifications::index');
    $routes->post('notificaciones/leer', 'Notifications::read');

    // Plan, créditos y pagos
    $routes->get('plan', 'Plan::index');
    $routes->post('plan/cancelar', 'Plan::cancel');
    $routes->post('plan/renovacion/desactivar', 'Plan::disableAutoRenew');
    $routes->post('plan/renovacion/tarjeta', 'Plan::cardUpdate', ['filter' => 'throttle:10,60']);
    $routes->post('plan/renovacion/reintentar', 'Plan::retryNow', ['filter' => 'throttle:5,60']);
    $routes->post('plan/tarjeta/(:num)/eliminar', 'Plan::removeCard/$1');
    $routes->get('creditos', 'Credits::index');
    $routes->post('creditos/comprar/(:num)', 'Credits::buy/$1', ['filter' => 'throttle:10,60']);
    $routes->post('creditos/promo', 'Credits::promo', ['filter' => 'throttle:10,60']);
    $routes->get('facturacion', 'Billing::index');
    $routes->get('api', 'Api::index');
    $routes->post('api/tokens', 'Api::createToken', ['filter' => 'throttle:10,60']);
    $routes->post('api/tokens/(:num)/revocar', 'Api::revokeToken/$1');
    $routes->post('api/webhooks', 'Api::createWebhook', ['filter' => 'throttle:10,60']);
    $routes->post('api/webhooks/(:num)/(eliminar|reactivar|secreto|probar)', 'Api::webhookAction/$1/$2', ['filter' => 'throttle:20,60']);
    $routes->post('facturacion', 'Billing::save', ['filter' => 'throttle:20,60']);

    // Perfil, privacidad y seguridad
    $routes->get('configuracion', 'Settings::index');
    $routes->post('configuracion/perfil', 'Settings::profile');
    $routes->post('configuracion/avatar', 'Settings::avatar', ['filter' => 'throttle:20,60']);
    $routes->post('configuracion/notificaciones', 'Settings::notifications');
    $routes->post('configuracion/direcciones', 'Settings::saveAddress');
    $routes->post('configuracion/direcciones/(:num)/eliminar', 'Settings::deleteAddress/$1');
    $routes->get('privacidad', 'Privacy::index');
    $routes->post('privacidad', 'Privacy::update');
    $routes->get('privacidad/exportar', 'Privacy::export', ['filter' => 'throttle:5,60']);
    $routes->post('privacidad/eliminar-cuenta', 'Privacy::delete', ['filter' => 'throttle:5,60']);
    $routes->post('privacidad/cancelar-eliminacion', 'Privacy::cancelDeletion');
    $routes->get('seguridad', 'Security::index');
    $routes->post('seguridad/contrasena', 'Security::password', ['filter' => 'throttle:10,60']);
    $routes->post('seguridad/email', 'Security::email', ['filter' => 'throttle:5,60']);
    $routes->post('seguridad/rut', 'Security::rut', ['filter' => 'throttle:10,60']);
    $routes->get('seguridad/2fa', 'Security::mfa');
    $routes->post('seguridad/2fa/activar', 'Security::mfaEnable', ['filter' => 'throttle:10,60']);
    $routes->post('seguridad/2fa/desactivar', 'Security::mfaDisable', ['filter' => 'throttle:10,60']);
    $routes->post('seguridad/2fa/codigos', 'Security::mfaCodes', ['filter' => 'throttle:10,60']);
    $routes->get('verificacion', 'Verification::index');
    $routes->post('verificacion/telefono', 'Verification::sendPhone', ['filter' => 'throttle:5,60']);
    $routes->post('verificacion/telefono/confirmar', 'Verification::confirmPhone', ['filter' => 'throttle:10,60']);
    $routes->post('verificacion/documento', 'Verification::document', ['filter' => 'throttle:5,60']);

    // Operaciones y reputación
    $routes->get('operaciones', 'Deals::index');
    $routes->post('operaciones/(:num)/completar', 'Deals::complete/$1');
    $routes->get('operaciones/(:num)/resena', 'Deals::reviewForm/$1');
    $routes->post('operaciones/(:num)/resena', 'Deals::review/$1', ['filter' => 'throttle:10,60']);
    $routes->get('resenas', 'Deals::received');
    $routes->post('resenas/(:num)/responder', 'Deals::reply/$1');

    // Moderación (apelaciones)
    $routes->get('moderacion', 'Moderation::index');
    $routes->post('apelaciones', 'Moderation::appeal', ['filter' => 'throttle:10,60']);

    // Paneles profesional y empresa
    $routes->get('profesional', 'Professional::index');
    $routes->post('profesional', 'Professional::save');
    $routes->post('profesional/portafolio', 'Professional::addPortfolio', ['filter' => 'throttle:20,60']);
    $routes->post('profesional/portafolio/(:num)/eliminar', 'Professional::removePortfolio/$1');
    $routes->get('empresa', 'Business::index');
    $routes->post('empresa', 'Business::save');
    $routes->post('empresa/logo', 'Business::logo', ['filter' => 'throttle:20,60']);
    $routes->post('empresa/sucursales', 'Business::saveBranch');
    $routes->post('empresa/sucursales/(:num)/eliminar', 'Business::deleteBranch/$1');
    $routes->post('empresa/equipo', 'Business::invite');
    $routes->post('empresa/equipo/(:num)/eliminar', 'Business::removeEmployee/$1');
});

// Contacto y cotización desde una publicación
$routes->post('publicacion/(:num)/contactar', 'Account\Messages::contact/$1', ['filter' => ['auth', 'throttle:20,60']]);
$routes->get('solicitudes/(:num)/cotizar', 'Account\Quotes::form/$1', ['filter' => 'auth']);
$routes->post('solicitudes/(:num)/cotizar', 'Account\Quotes::send/$1', ['filter' => ['auth', 'throttle:20,60']]);

// Planes: suscripción
$routes->post('planes/(:segment)/suscribir', 'Plans::subscribe/$1', ['filter' => ['auth', 'throttle:10,60']]);

// ---------------------------------------------------------------------------
// Administración
// ---------------------------------------------------------------------------
$routes->group('admin', ['namespace' => 'App\Controllers\Admin', 'filter' => ['auth', 'permission:admin.access', 'mfa']], static function ($routes): void {
    $routes->get('', 'Dashboard::index');

    $routes->get('usuarios', 'Users::index', ['filter' => 'permission:users.view']);
    $routes->get('usuarios/(:num)', 'Users::show/$1', ['filter' => 'permission:users.view']);
    $routes->post('usuarios/(:num)/rol', 'Users::role/$1', ['filter' => 'permission:users.change_role']);
    $routes->post('usuarios/(:num)/estado', 'Users::status/$1', ['filter' => 'permission:users.suspend']);
    $routes->post('usuarios/(:num)/rut', 'Users::revealRut/$1', ['filter' => 'permission:users.view_sensitive']);
    $routes->post('usuarios/(:num)/mfa/restablecer', 'Users::resetMfa/$1', ['filter' => 'permission:roles.assign_admin']);
    $routes->post('usuarios/(:num)/creditos', 'Users::credits/$1', ['filter' => 'permission:credits.manage']);

    $routes->get('publicaciones', 'Listings::index', ['filter' => 'permission:listings.manage']);
    $routes->get('publicaciones/(:num)', 'Listings::show/$1', ['filter' => 'permission:listings.manage']);
    $routes->post('publicaciones/(:num)/(aprobar|rechazar|pausar|eliminar)', 'Listings::action/$1/$2', ['filter' => 'permission:listings.moderate']);
    $routes->get('propiedades', 'Properties::index', ['filter' => 'permission:listings.manage']);

    $routes->get('categorias', 'Categories::index', ['filter' => 'permission:categories.manage']);
    $routes->post('categorias', 'Categories::save', ['filter' => 'permission:categories.manage']);
    $routes->post('categorias/(:num)/(subir|bajar|activar|desactivar)', 'Categories::move/$1/$2', ['filter' => 'permission:categories.manage']);
    $routes->post('subcategorias', 'Categories::saveSub', ['filter' => 'permission:categories.manage']);
    $routes->post('subcategorias/(:num)/(subir|bajar|activar|desactivar)', 'Categories::moveSub/$1/$2', ['filter' => 'permission:categories.manage']);

    $routes->get('empresas', 'Businesses::index', ['filter' => 'permission:businesses.manage']);
    $routes->get('profesionales', 'Professionals::index', ['filter' => 'permission:businesses.manage']);
    $routes->get('verificaciones', 'Verifications::index', ['filter' => 'permission:users.edit']);
    $routes->post('verificaciones/(:num)/(aprobar|rechazar)', 'Verifications::decide/$1/$2', ['filter' => 'permission:users.edit']);

    $routes->get('reportes', 'Reports::index', ['filter' => 'permission:reports.handle']);
    $routes->post('reportes/(:num)', 'Reports::resolve/$1', ['filter' => 'permission:reports.handle']);
    $routes->get('moderacion', 'Moderation::index', ['filter' => 'permission:listings.moderate']);
    $routes->post('moderacion/(:num)', 'Moderation::decide/$1', ['filter' => 'permission:listings.moderate']);
    $routes->get('imagenes', 'Images::index', ['filter' => 'permission:images.moderate']);
    $routes->post('imagenes/(:num)', 'Images::decide/$1', ['filter' => 'permission:images.moderate']);
    $routes->get('apelaciones', 'Appeals::index', ['filter' => 'permission:appeals.handle']);
    $routes->post('apelaciones/(:num)', 'Appeals::decide/$1', ['filter' => 'permission:appeals.handle']);

    $routes->get('pagos', 'Payments::index', ['filter' => 'permission:payments.view']);
    $routes->post('pagos/(:num)/reembolsar', 'Payments::refund/$1', ['filter' => 'permission:subscriptions.manage']);
    $routes->get('documentos', 'TaxDocuments::index', ['filter' => 'permission:billing.manage']);
    $routes->get('documentos/exportar', 'TaxDocuments::export', ['filter' => ['permission:billing.manage', 'throttle:10,60']]);
    $routes->get('documentos/(:num)', 'TaxDocuments::show/$1', ['filter' => 'permission:billing.manage']);
    $routes->post('documentos/(:num)/emitir', 'TaxDocuments::issue/$1', ['filter' => ['permission:billing.manage', 'throttle:30,60']]);
    $routes->post('documentos/(:num)/actualizar', 'TaxDocuments::refresh/$1', ['filter' => 'permission:billing.manage']);
    $routes->post('documentos/(:num)/anular', 'TaxDocuments::void/$1', ['filter' => 'permission:billing.manage']);
    $routes->get('planes', 'Plans::index', ['filter' => 'permission:plans.manage']);
    $routes->post('planes/(:num)', 'Plans::save/$1', ['filter' => 'permission:plans.manage']);
    $routes->get('creditos', 'Credits::index', ['filter' => 'permission:credits.manage']);
    $routes->post('creditos/paquetes', 'Credits::savePackage', ['filter' => 'permission:credits.manage']);
    $routes->post('creditos/promos', 'Credits::savePromo', ['filter' => 'permission:credits.manage']);
    $routes->get('suscripciones', 'Subscriptions::index', ['filter' => 'permission:subscriptions.manage']);
    $routes->post('suscripciones/(:num)/cancelar', 'Subscriptions::cancel/$1', ['filter' => 'permission:subscriptions.manage']);
    $routes->get('anuncios', 'Ads::index', ['filter' => 'permission:ads.manage']);
    $routes->post('anuncios', 'Ads::save', ['filter' => 'permission:ads.manage']);
    $routes->post('anuncios/(:num)/(activar|pausar|eliminar)', 'Ads::action/$1/$2', ['filter' => 'permission:ads.manage']);

    $routes->get('logs', 'Logs::index', ['filter' => 'permission:logs.view']);
    $routes->get('analitica', 'Analytics::index', ['filter' => 'permission:analytics.view']);
    $routes->get('configuracion', 'Settings::index', ['filter' => 'permission:settings.manage']);
    $routes->post('configuracion', 'Settings::save', ['filter' => 'permission:settings.manage']);
});

// ---------------------------------------------------------------------------
// API pública v1 (token Bearer personal; plan con api_access). Sin sesión ni CSRF. Ver docs/API.md
// ---------------------------------------------------------------------------
$routes->group('api/v1', ['namespace' => 'App\Controllers\Api\V1', 'filter' => 'apiauth'], static function ($routes): void {
    $routes->get('me', 'Me::index');

    $routes->get('listings', 'Listings::index');
    $routes->post('listings', 'Listings::create');
    $routes->get('listings/(:num)', 'Listings::show/$1');
    $routes->patch('listings/(:num)', 'Listings::update/$1');
    $routes->delete('listings/(:num)', 'Listings::delete/$1');
    $routes->post('listings/(:num)/(publish|pause|resume|close|renew)', 'Listings::action/$1/$2');
    $routes->post('listings/(:num)/images', 'Listings::addImage/$1');
    $routes->delete('listings/(:num)/images/(:num)', 'Listings::removeImage/$1/$2');

    $routes->get('search', 'Search::index');
    $routes->get('categories', 'Catalog::categories');
    $routes->get('communes', 'Catalog::communes');
    $routes->get('leads', 'Leads::index');
});
// Cualquier otra ruta /api/v1/* responde JSON (no la página 404 del sitio).
$routes->match(['get', 'post', 'put', 'patch', 'delete'], 'api/v1/(:any)', 'Api\V1\Fallback::notFound');

// ---------------------------------------------------------------------------
// Secciones de categorías creadas desde Administración (slug dinámico).
// Debe ir AL FINAL: cualquier ruta anterior tiene prioridad y Catalog responde 404 si el slug no existe.
// ---------------------------------------------------------------------------
$routes->get('(:segment)', 'Catalog::section/$1');
$routes->get('(:segment)/(:segment)', 'Catalog::section/$1/$2');
