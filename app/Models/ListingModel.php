<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ModerationVerdict;

/**
 * Tabla `listings`.
 *
 * @custom (modelo editado a mano: el generador de modelos no lo sobrescribe)
 */
class ListingModel extends BaseModel
{
    protected $table          = 'listings';
    protected $returnType     = \App\Entities\Listing::class;
    protected $useSoftDeletes = true;
    protected $useTimestamps  = true;

    protected $allowedFields = [
        'user_id', 'type', 'status', 'category_id', 'subcategory_id', 'title', 'slug', 'description',
        'price', 'currency', 'price_mode', 'price_clp', 'region_id', 'commune_id', 'city', 'address_private',
        'lat', 'lng', 'exact_lat', 'exact_lng', 'location_precision', 'show_phone', 'contact_phone', 'tags',
        'search_text', 'views_count', 'favorites_count', 'contacts_count', 'conversions_count', 'impressions_count',
        'quotes_count', 'reports_count', 'moderation_status', 'moderation_score', 'moderation_flags', 'risk_score',
        'rejection_reason', 'content_hash', 'featured_until', 'promoted_until', 'sponsored_until', 'wizard_step',
        'published_at', 'expires_at', 'renewed_at', 'closed_at',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'tags'             => '?json-array',
        'moderation_flags' => '?json-array',
    ];

    /**
     * Columnas SEGURAS para consultas públicas: excluye coordenadas exactas, dirección
     * privada y el texto de búsqueda interno.
     */
    private const PUBLIC_COLUMNS = [
        'id', 'user_id', 'type', 'status', 'category_id', 'subcategory_id', 'title', 'slug', 'description', 'price',
        'currency', 'price_mode', 'price_clp', 'region_id', 'commune_id', 'city', 'lat', 'lng', 'location_precision',
        'show_phone', 'contact_phone', 'tags', 'views_count', 'favorites_count', 'contacts_count', 'conversions_count',
        'impressions_count', 'quotes_count', 'reports_count', 'moderation_status', 'featured_until', 'promoted_until',
        'sponsored_until', 'published_at', 'expires_at', 'closed_at', 'created_at', 'updated_at',
    ];

    /**
     * Consulta "tarjeta": publicación + ubicación + portada + datos del tipo + vendedor,
     * lista para renderizar ListingCard/PropertyCard/ServiceCard sin consultas adicionales.
     * Se pueden encadenar `where()`, `orderBy()`, etc. y terminar con `findAll()`.
     */
    public function cardQuery(): static
    {
        $cols = implode(', ', array_map(static fn (string $c): string => 'listings.' . $c, self::PUBLIC_COLUMNS));
        $visible = ModerationVerdict::visibleSql();

        $select = $cols . ', '
            . 'communes.name AS commune_name, communes.slug AS commune_slug, regions.name AS region_name, '
            . 'cat.name AS category_name, cat.slug AS category_slug, sub.name AS subcategory_name, sub.slug AS subcategory_slug, '
            . "(SELECT ma.uuid FROM listing_images li JOIN media_assets ma ON ma.id = li.media_asset_id AND ma.deleted_at IS NULL AND ma.moderation_status IN ({$visible}) "
            . 'WHERE li.listing_id = listings.id ORDER BY li.is_primary DESC, li.position ASC LIMIT 1) AS cover_uuid, '
            . 'properties.operation AS property_operation, properties.bedrooms, properties.bathrooms, properties.built_area, properties.land_area, '
            . 'properties.parking_spots, properties.common_expenses, '
            . 'products.item_condition, products.brand, products.deal_type, '
            . 'services.price_unit, services.modality, services.coverage_type, '
            . 'requests.budget_min, requests.budget_max, requests.budget_currency, requests.urgency, requests.request_state, requests.target_kind, '
            . 'users.first_name AS seller_first_name, users.last_name AS seller_last_name, users.uuid AS seller_uuid, '
            . 'users.email_verified_at AS seller_email_verified, users.phone_verified_at AS seller_phone_verified, '
            . 'users.identity_verified_at AS seller_identity_verified, users.business_verified_at AS seller_business_verified, '
            . 'up.display_name_mode AS seller_name_mode, up.alias AS seller_alias, up.rating_avg AS seller_rating, up.rating_count AS seller_rating_count';

        return $this->select($select, false)
            ->join('communes', 'communes.id = listings.commune_id', 'left')
            ->join('regions', 'regions.id = listings.region_id', 'left')
            ->join('categories cat', 'cat.id = listings.category_id', 'left')
            ->join('subcategories sub', 'sub.id = listings.subcategory_id', 'left')
            ->join('properties', 'properties.listing_id = listings.id', 'left')
            ->join('products', 'products.listing_id = listings.id', 'left')
            ->join('services', 'services.listing_id = listings.id', 'left')
            ->join('requests', 'requests.listing_id = listings.id', 'left')
            ->join('users', 'users.id = listings.user_id', 'left')
            ->join('user_profiles up', 'up.user_id = users.id', 'left');
    }

    /** Solo publicaciones visibles públicamente. */
    public function publiclyVisible(): static
    {
        return $this->where('listings.status', 'published')
            ->groupStart()->where('listings.expires_at', null)->orWhere('listings.expires_at >', now_db())->groupEnd();
    }
}
