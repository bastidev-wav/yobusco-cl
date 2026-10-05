<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Catálogo de permisos y asignación por rol (fuente para RolePermissionSeeder).
 * La autorización real se evalúa en el servidor (filtros + políticas de servicio),
 * nunca solo ocultando botones en la interfaz.
 */
class Roles extends BaseConfig
{
    /**
     * @var array<string, array{0: string, 1: string}> código => [grupo, nombre]
     */
    public array $permissions = [
        // Usuario
        'listings.create'        => ['Publicaciones', 'Crear publicaciones'],
        'listings.manage_own'    => ['Publicaciones', 'Gestionar publicaciones propias'],
        'chat.use'               => ['Mensajería', 'Usar mensajería'],
        'favorites.use'          => ['Favoritos', 'Guardar favoritos'],
        'reports.create'         => ['Reportes', 'Reportar contenido'],
        'reviews.create'         => ['Reputación', 'Dejar reseñas'],
        'quotes.send'            => ['Cotizaciones', 'Enviar cotizaciones'],
        'leads.view'             => ['Cotizaciones', 'Ver solicitudes/leads'],
        'professional.manage'    => ['Perfiles', 'Gestionar perfil profesional'],
        'business.manage'        => ['Perfiles', 'Gestionar perfil de empresa'],
        // Staff
        'admin.access'           => ['Administración', 'Acceder al panel de administración'],
        'listings.moderate'      => ['Moderación', 'Moderar publicaciones'],
        'images.moderate'        => ['Moderación', 'Moderar imágenes'],
        'reports.handle'         => ['Moderación', 'Gestionar reportes'],
        'appeals.handle'         => ['Moderación', 'Resolver apelaciones'],
        'listings.manage'        => ['Administración', 'Gestionar todas las publicaciones'],
        'users.view'             => ['Usuarios', 'Ver usuarios'],
        'users.edit'             => ['Usuarios', 'Editar usuarios'],
        'users.suspend'          => ['Usuarios', 'Suspender / reactivar usuarios'],
        'users.view_sensitive'   => ['Usuarios', 'Ver datos sensibles (RUT, dirección)'],
        'users.change_role'      => ['Usuarios', 'Cambiar roles'],
        'categories.manage'      => ['Catálogo', 'Gestionar categorías'],
        'plans.manage'           => ['Monetización', 'Gestionar planes'],
        'payments.view'          => ['Monetización', 'Ver pagos'],
        'billing.manage'         => ['Monetización', 'Gestionar documentos tributarios (boletas, facturas, notas de crédito)'],
        'subscriptions.manage'   => ['Monetización', 'Gestionar suscripciones'],
        'credits.manage'         => ['Monetización', 'Gestionar créditos y promociones'],
        'ads.manage'             => ['Monetización', 'Gestionar anuncios'],
        'businesses.manage'      => ['Administración', 'Gestionar empresas y profesionales'],
        'analytics.view'         => ['Administración', 'Ver analítica'],
        'logs.view'              => ['Administración', 'Ver registros de auditoría'],
        'settings.manage'        => ['Sistema', 'Editar configuración general'],
        'roles.assign_admin'     => ['Sistema', 'Asignar roles de administrador'],
    ];

    /** Permisos base de cualquier usuario autenticado. */
    private const BASE = ['listings.create', 'listings.manage_own', 'chat.use', 'favorites.use', 'reports.create', 'reviews.create'];

    /**
     * Permisos por rol. '*' = todos; 'except' excluye permisos puntuales.
     *
     * @return array<string, array{grants: list<string>|string, except?: list<string>}>
     */
    public function grants(): array
    {
        $professional = [...self::BASE, 'quotes.send', 'leads.view', 'professional.manage'];
        $business     = [...$professional, 'business.manage'];

        return [
            'USER'         => ['grants' => self::BASE],
            'PROFESSIONAL' => ['grants' => $professional],
            'BUSINESS'     => ['grants' => $business],
            'REAL_ESTATE'  => ['grants' => $business],
            'MODERATOR'    => ['grants' => [
                ...self::BASE, 'admin.access', 'listings.moderate', 'images.moderate',
                'reports.handle', 'appeals.handle', 'users.view',
            ]],
            'ADMIN'        => ['grants' => '*', 'except' => ['roles.assign_admin']],
            'SUPER_ADMIN'  => ['grants' => '*'],
        ];
    }
}
