<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Definición de las "features" que un plan puede habilitar o limitar.
 *
 * Los valores concretos por plan viven en la tabla `plan_features` (editables
 * desde Administración); aquí solo se definen claves, tipo y etiquetas. Un valor
 * numérico de -1 significa "ilimitado". Ningún Controller debe codificar límites.
 */
class Features extends BaseConfig
{
    public const UNLIMITED = -1;

    /**
     * @var array<string, array{label: string, type: string, group: string, help?: string, options?: array<int,string>}>
     */
    public array $definitions = [
        'max_active_listings'  => ['label' => 'Publicaciones activas',            'type' => 'int',  'group' => 'Publicaciones', 'help' => '-1 = ilimitadas'],
        'max_images_per_listing' => ['label' => 'Fotos por publicación',          'type' => 'int',  'group' => 'Publicaciones'],
        'listing_duration_days' => ['label' => 'Duración de cada publicación (días)', 'type' => 'int', 'group' => 'Publicaciones'],
        'max_featured_listings' => ['label' => 'Destacadas simultáneas',          'type' => 'int',  'group' => 'Visibilidad', 'help' => '-1 = ilimitadas'],
        'promotion_discount_pct' => ['label' => 'Descuento en promociones (%)',   'type' => 'int',  'group' => 'Visibilidad'],
        'monthly_credits'      => ['label' => 'Créditos incluidos por mes',       'type' => 'int',  'group' => 'Visibilidad'],
        'max_quotes_per_month' => ['label' => 'Cotizaciones enviadas por mes',    'type' => 'int',  'group' => 'Herramientas', 'help' => '-1 = ilimitadas'],
        'can_receive_leads'    => ['label' => 'Aviso de solicitudes que coinciden contigo', 'type' => 'bool', 'group' => 'Herramientas'],
        'analytics_level'      => ['label' => 'Estadísticas',                     'type' => 'int',  'group' => 'Herramientas', 'options' => [0 => 'Sin estadísticas', 1 => 'Básicas', 2 => 'Avanzadas']],
        'can_use_ai'           => ['label' => 'Asistente con IA',                 'type' => 'bool', 'group' => 'Herramientas'],
        'can_create_professional_profile' => ['label' => 'Perfil profesional',    'type' => 'bool', 'group' => 'Perfiles'],
        'can_create_business_profile'     => ['label' => 'Perfil de empresa',     'type' => 'bool', 'group' => 'Perfiles'],
        'max_branches'         => ['label' => 'Sucursales',                       'type' => 'int',  'group' => 'Empresa', 'help' => '-1 = ilimitadas'],
        'max_team_members'     => ['label' => 'Miembros del equipo',              'type' => 'int',  'group' => 'Empresa', 'help' => '-1 = ilimitados'],
        'can_run_campaigns'    => ['label' => 'Campañas de visibilidad',          'type' => 'bool', 'group' => 'Empresa'],
        'priority_support'     => ['label' => 'Soporte prioritario',              'type' => 'bool', 'group' => 'Soporte'],
        'api_access'           => ['label' => 'Acceso por API / integraciones',   'type' => 'bool', 'group' => 'Soporte'],
    ];

    /**
     * Valores por defecto por plan (usados por el seeder; luego se administran en BD).
     *
     * @var array<string, array<string, int|bool>>
     */
    public array $planDefaults = [
        'free' => [
            'max_active_listings' => 3, 'max_images_per_listing' => 5, 'listing_duration_days' => 30,
            'max_featured_listings' => 1, 'promotion_discount_pct' => 0, 'monthly_credits' => 0,
            'max_quotes_per_month' => 5, 'can_receive_leads' => false, 'analytics_level' => 0, 'can_use_ai' => false,
            'can_create_professional_profile' => true, 'can_create_business_profile' => false,
            'max_branches' => 0, 'max_team_members' => 0, 'can_run_campaigns' => false,
            'priority_support' => false, 'api_access' => false,
        ],
        'plus' => [
            'max_active_listings' => 20, 'max_images_per_listing' => 10, 'listing_duration_days' => 45,
            'max_featured_listings' => 3, 'promotion_discount_pct' => 10, 'monthly_credits' => 0,
            'max_quotes_per_month' => 30, 'can_receive_leads' => true, 'analytics_level' => 1, 'can_use_ai' => false,
            'can_create_professional_profile' => true, 'can_create_business_profile' => false,
            'max_branches' => 0, 'max_team_members' => 0, 'can_run_campaigns' => false,
            'priority_support' => false, 'api_access' => false,
        ],
        'pro' => [
            'max_active_listings' => -1, 'max_images_per_listing' => 20, 'listing_duration_days' => 60,
            'max_featured_listings' => 10, 'promotion_discount_pct' => 20, 'monthly_credits' => 10,
            'max_quotes_per_month' => -1, 'can_receive_leads' => true, 'analytics_level' => 2, 'can_use_ai' => true,
            'can_create_professional_profile' => true, 'can_create_business_profile' => false,
            'max_branches' => 0, 'max_team_members' => 0, 'can_run_campaigns' => false,
            'priority_support' => true, 'api_access' => false,
        ],
        'empresa' => [
            'max_active_listings' => -1, 'max_images_per_listing' => 30, 'listing_duration_days' => 90,
            'max_featured_listings' => 30, 'promotion_discount_pct' => 30, 'monthly_credits' => 30,
            'max_quotes_per_month' => -1, 'can_receive_leads' => true, 'analytics_level' => 2, 'can_use_ai' => true,
            'can_create_professional_profile' => true, 'can_create_business_profile' => true,
            'max_branches' => 3, 'max_team_members' => 5, 'can_run_campaigns' => true,
            'priority_support' => true, 'api_access' => false,
        ],
        'business_plus' => [
            'max_active_listings' => -1, 'max_images_per_listing' => 40, 'listing_duration_days' => 120,
            'max_featured_listings' => -1, 'promotion_discount_pct' => 40, 'monthly_credits' => 100,
            'max_quotes_per_month' => -1, 'can_receive_leads' => true, 'analytics_level' => 2, 'can_use_ai' => true,
            'can_create_professional_profile' => true, 'can_create_business_profile' => true,
            'max_branches' => -1, 'max_team_members' => -1, 'can_run_campaigns' => true,
            'priority_support' => true, 'api_access' => true,
        ],
    ];

    /** Costo en créditos por día de cada tipo de promoción (ajustable en Admin > Configuración). */
    public array $promotionCostPerDay = ['featured' => 2, 'promoted' => 4, 'sponsored' => 8];

    /** @var list<int> duración permitida de una promoción, en días */
    public array $promotionDurations = [3, 7, 15, 30];
}
