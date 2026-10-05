<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Catálogo de configuraciones editables desde Administración (tabla `settings`).
 * Define clave, sección, tipo, valor por defecto y si es público (visible en vistas/JS).
 */
final class SettingDefinitions
{
    /**
     * @return array<string, array{section: string, type: string, label: string, default: mixed, description?: string, public?: bool}>
     */
    public static function all(): array
    {
        return [
            // ---- General ----
            'site.name'            => ['section' => 'general', 'type' => 'string', 'label' => 'Nombre del sitio', 'default' => 'YoBusco', 'public' => true],
            'site.tagline'         => ['section' => 'general', 'type' => 'string', 'label' => 'Lema', 'default' => 'Busca. Publica. Encuentra.', 'public' => true],
            'site.proposition'     => ['section' => 'general', 'type' => 'string', 'label' => 'Propuesta de valor', 'default' => 'Tú dices qué necesitas. Nosotros te ayudamos a encontrarlo.', 'public' => true],
            'site.contact_email'   => ['section' => 'general', 'type' => 'email', 'label' => 'Email de contacto', 'default' => 'hola@yobusco.cl', 'public' => true],
            'site.logo_url'        => ['section' => 'general', 'type' => 'url', 'label' => 'URL del logo (opcional)', 'default' => '', 'description' => 'Déjalo vacío para usar el logo por defecto.', 'public' => true],
            'site.primary_color'   => ['section' => 'general', 'type' => 'color', 'label' => 'Color principal', 'default' => '#FF8800', 'public' => true],
            'site.maintenance'     => ['section' => 'general', 'type' => 'bool', 'label' => 'Modo mantenimiento', 'default' => false, 'description' => 'Solo el personal con acceso al panel podrá navegar.'],
            'site.maintenance_message' => ['section' => 'general', 'type' => 'text', 'label' => 'Mensaje de mantenimiento', 'default' => 'Estamos mejorando YoBusco. Volvemos en unos minutos.'],

            // ---- Publicaciones y límites ----
            'listing.auto_publish_clean' => ['section' => 'limits', 'type' => 'bool', 'label' => 'Publicar automáticamente si pasa la moderación', 'default' => true, 'description' => 'Si se desactiva, toda publicación pasa por revisión manual.'],
            'listing.require_email_verified' => ['section' => 'limits', 'type' => 'bool', 'label' => 'Exigir email verificado para publicar', 'default' => true],
            'listing.require_phone_verified' => ['section' => 'limits', 'type' => 'bool', 'label' => 'Exigir teléfono verificado para publicar', 'default' => false],
            'listing.max_per_day_new_accounts' => ['section' => 'limits', 'type' => 'int', 'label' => 'Publicaciones diarias en cuentas nuevas', 'default' => 5],
            'listing.max_active_requests' => ['section' => 'limits', 'type' => 'int', 'label' => 'Solicitudes activas por usuario', 'default' => 10, 'description' => 'Las solicitudes ("Estoy buscando") no consumen el cupo del plan.'],
            'quotes.max_per_request' => ['section' => 'limits', 'type' => 'int', 'label' => 'Máximo de cotizaciones por solicitud', 'default' => 15],

            // ---- Precios y finanzas ----
            'finance.uf_value'     => ['section' => 'pricing', 'type' => 'int', 'label' => 'Valor UF (CLP)', 'default' => 39000, 'description' => 'Se usa para ordenar y filtrar precios en UF. Actualízalo periódicamente.', 'public' => true],
            'finance.usd_value'    => ['section' => 'pricing', 'type' => 'int', 'label' => 'Valor USD (CLP)', 'default' => 950, 'public' => true],
            'promo.cost_featured'  => ['section' => 'pricing', 'type' => 'int', 'label' => 'Créditos por día: Destacada', 'default' => 2],
            'promo.cost_promoted'  => ['section' => 'pricing', 'type' => 'int', 'label' => 'Créditos por día: Promocionada', 'default' => 4],
            'promo.cost_sponsored' => ['section' => 'pricing', 'type' => 'int', 'label' => 'Créditos por día: Patrocinada', 'default' => 8],

            // ---- Redes sociales ----
            'social.facebook'      => ['section' => 'social', 'type' => 'url', 'label' => 'Facebook', 'default' => '', 'public' => true],
            'social.instagram'     => ['section' => 'social', 'type' => 'url', 'label' => 'Instagram', 'default' => '', 'public' => true],
            'social.x'             => ['section' => 'social', 'type' => 'url', 'label' => 'X (Twitter)', 'default' => '', 'public' => true],
            'social.youtube'       => ['section' => 'social', 'type' => 'url', 'label' => 'YouTube', 'default' => '', 'public' => true],
            'social.linkedin'      => ['section' => 'social', 'type' => 'url', 'label' => 'LinkedIn', 'default' => '', 'public' => true],
            'social.tiktok'        => ['section' => 'social', 'type' => 'url', 'label' => 'TikTok', 'default' => '', 'public' => true],

            // ---- SEO ----
            'seo.default_title'    => ['section' => 'seo', 'type' => 'string', 'label' => 'Título por defecto', 'default' => 'YoBusco | Busca. Publica. Encuentra.', 'public' => true],
            'seo.default_description' => ['section' => 'seo', 'type' => 'text', 'label' => 'Descripción por defecto', 'default' => 'Marketplace chileno: busca productos, servicios y propiedades, publica lo que ofreces o lo que necesitas y recibe cotizaciones.', 'public' => true],
            'seo.og_image'         => ['section' => 'seo', 'type' => 'url', 'label' => 'Imagen Open Graph por defecto', 'default' => '', 'public' => true],
            'seo.allow_indexing'   => ['section' => 'seo', 'type' => 'bool', 'label' => 'Permitir indexación en buscadores', 'default' => true],

            // ---- Asistente con IA ----
            'ai.enabled'           => ['section' => 'ai', 'type' => 'bool', 'label' => 'Activar el asistente con IA', 'default' => true, 'description' => 'Requiere la clave del proveedor en .env (ai.apiKey) y un plan con asistente con IA.'],
            'ai.daily_limit'       => ['section' => 'ai', 'type' => 'int', 'label' => 'Sugerencias diarias por usuario', 'default' => 30, 'description' => 'Controla el costo del proveedor de IA.'],

            // ---- Seguridad ----
            'security.require_2fa_staff' => ['section' => 'security', 'type' => 'bool', 'label' => 'Exigir verificación en dos pasos al personal del panel', 'default' => ENVIRONMENT === 'production', 'description' => 'Quien tenga acceso a Administración deberá activar la verificación en dos pasos (app autenticadora) para entrar. Activo por defecto en producción.'],

            // ---- Facturación (SII) ----
            'tax.enabled'          => ['section' => 'tax', 'type' => 'bool', 'label' => 'Generar documentos tributarios por cada pago', 'default' => true, 'description' => 'Cada pago confirmado crea una boleta o factura pendiente de emitir en Administración > Documentos SII.'],
            'tax.issuer_name'      => ['section' => 'tax', 'type' => 'string', 'label' => 'Razón social del emisor', 'default' => ''],
            'tax.issuer_rut'       => ['section' => 'tax', 'type' => 'string', 'label' => 'RUT del emisor', 'default' => '', 'description' => 'Ej.: 76.123.456-7'],
            'tax.issuer_activity'  => ['section' => 'tax', 'type' => 'string', 'label' => 'Giro del emisor', 'default' => ''],
            'tax.issuer_address'   => ['section' => 'tax', 'type' => 'string', 'label' => 'Dirección del emisor (casa matriz)', 'default' => ''],
            'tax.issuer_commune'   => ['section' => 'tax', 'type' => 'string', 'label' => 'Comuna del emisor', 'default' => ''],

            // ---- Email ----
            'mail.from_name'       => ['section' => 'email', 'type' => 'string', 'label' => 'Nombre del remitente', 'default' => 'YoBusco'],
            'mail.from_address'    => ['section' => 'email', 'type' => 'email', 'label' => 'Email del remitente', 'default' => 'no-reply@yobusco.cl'],
            'mail.footer_text'     => ['section' => 'email', 'type' => 'text', 'label' => 'Texto al pie de los emails', 'default' => 'Recibes este correo porque tienes una cuenta en YoBusco.'],

            // ---- Matching ----
            'matching.weights'     => ['section' => 'matching', 'type' => 'json', 'label' => 'Pesos del matching', 'default' => ['category' => 30, 'location' => 25, 'budget' => 20, 'availability' => 10, 'requirements' => 15], 'description' => 'Pesos relativos (se normalizan a 100%): category, location, budget, availability, requirements.'],
            'matching.min_score'   => ['section' => 'matching', 'type' => 'int', 'label' => 'Puntaje mínimo para notificar una coincidencia', 'default' => 70],

            // ---- Publicidad ----
            'ads.enabled'          => ['section' => 'ads', 'type' => 'bool', 'label' => 'Mostrar anuncios publicitarios', 'default' => false, 'description' => 'La confianza es prioridad: los anuncios están desactivados por defecto y se muestran siempre etiquetados.', 'public' => true],
        ];
    }

    /** @return list<string> secciones en orden */
    public static function sections(): array
    {
        return array_keys(self::sectionLabels());
    }

    /** @return array<string, string> */
    public static function sectionLabels(): array
    {
        return [
            'general'  => 'General',
            'limits'   => 'Publicaciones y límites',
            'pricing'  => 'Precios y finanzas',
            'tax'      => 'Facturación (SII)',
            'security' => 'Seguridad',
            'ai'       => 'Asistente con IA',
            'social'   => 'Redes sociales',
            'seo'      => 'SEO',
            'email'    => 'Email',
            'matching' => 'Matching',
            'ads'      => 'Publicidad',
        ];
    }
}
