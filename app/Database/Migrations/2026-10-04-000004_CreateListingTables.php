<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Blueprint;
use App\Database\YoMigration;

/**
 * Núcleo del marketplace: publicaciones, imágenes, atributos y tablas de detalle
 * por tipo (productos, servicios, solicitudes, propiedades).
 */
class CreateListingTables extends YoMigration
{
    protected function tableList(): array
    {
        return [
            'listings', 'listing_images', 'listing_attributes', 'products', 'services',
            'requests', 'properties', 'property_features', 'listing_promotions',
        ];
    }

    public function up(): void
    {
        $types    = ['PRODUCT', 'SERVICE', 'REQUEST', 'JOB', 'PROPERTY_SALE', 'PROPERTY_RENT', 'BUSINESS', 'OTHER'];
        $statuses = ['draft', 'pending', 'published', 'paused', 'sold', 'rented', 'expired', 'rejected', 'deleted'];

        $this->make('listings', static function (Blueprint $t) use ($types, $statuses): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->enum('type', $types, 'PRODUCT');
            $t->enum('status', $statuses, 'draft');
            $t->foreignId('category_id', 'categories', true, 'SET NULL');
            $t->foreignId('subcategory_id', 'subcategories', true, 'SET NULL');
            $t->string('title', 160, true);
            $t->string('slug', 200, true);
            $t->text('description');
            // Precio
            $t->decimal('price', 14, 2);
            $t->enum('currency', ['CLP', 'UF', 'USD'], 'CLP');
            $t->enum('price_mode', ['fixed', 'from', 'negotiable', 'on_request', 'free'], 'fixed');
            $t->bigInt('price_clp', true, true);
            // Ubicación (lat/lng son los PÚBLICOS; exact_* nunca se expone)
            $t->foreignId('region_id', 'regions', true, 'SET NULL');
            $t->foreignId('commune_id', 'communes', true, 'SET NULL');
            $t->string('city', 100, true);
            $t->string('address_private', 255, true);
            $t->decimal('lat', 10, 7);
            $t->decimal('lng', 10, 7);
            $t->decimal('exact_lat', 10, 7);
            $t->decimal('exact_lng', 10, 7);
            $t->enum('location_precision', ['exact', 'approximate', 'commune'], 'approximate');
            // Contacto
            $t->bool('show_phone', 0);
            $t->string('contact_phone', 20, true);
            // Búsqueda y etiquetas
            $t->json('tags');
            $t->mediumText('search_text');
            // Estadísticas
            $t->int('views_count', true, false, 0);
            $t->int('favorites_count', true, false, 0);
            $t->int('contacts_count', true, false, 0);
            $t->int('conversions_count', true, false, 0);
            $t->int('impressions_count', true, false, 0);
            $t->int('quotes_count', true, false, 0);
            $t->int('reports_count', true, false, 0);
            // Moderación
            $t->enum('moderation_status', ['not_reviewed', 'approved', 'flagged', 'rejected'], 'not_reviewed');
            $t->decimal('moderation_score', 5, 2);
            $t->json('moderation_flags');
            $t->smallInt('risk_score', true, false, 0);
            $t->string('rejection_reason', 500, true);
            $t->char('content_hash', 64, true);
            // Visibilidad pagada
            $t->dateTime('featured_until');
            $t->dateTime('promoted_until');
            $t->dateTime('sponsored_until');
            // Ciclo de vida
            $t->tinyInt('wizard_step', true, false, 1);
            $t->dateTime('published_at');
            $t->dateTime('expires_at');
            $t->dateTime('renewed_at');
            $t->dateTime('closed_at');
            $t->timestamps();
            $t->softDeletes();

            $t->index('status', 'published_at');
            $t->index('type', 'status');
            $t->index('category_id', 'status');
            $t->index('subcategory_id');
            $t->index('commune_id');
            $t->index('region_id');
            $t->index('user_id', 'status');
            $t->index('price_clp');
            $t->index('expires_at');
            $t->index('content_hash');
            $t->index('featured_until');
            $t->index('lat', 'lng');
            $t->fulltext('title');
            $t->fulltext('title', 'search_text');
        });

        $this->make('listing_images', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('listing_id', 'listings');
            $t->foreignId('media_asset_id', 'media_assets');
            $t->smallInt('position', true, false, 0);
            $t->bool('is_primary', 0);
            $t->string('role', 20, false, 'photo');
            $t->string('caption', 160, true);
            $t->dateTime('created_at');
            $t->unique('listing_id', 'media_asset_id');
            $t->index('listing_id', 'position');
        });

        $this->make('listing_attributes', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('listing_id', 'listings');
            $t->string('attr_key', 60);
            $t->string('attr_value', 500, true);
            $t->decimal('value_num', 16, 2);
            $t->unique('listing_id', 'attr_key');
            $t->index('attr_key', 'value_num');
        });

        $this->make('products', static function (Blueprint $t): void {
            $t->foreignId('listing_id', 'listings');
            $t->primary('listing_id');
            $t->enum('deal_type', ['sale', 'trade', 'sale_or_trade'], 'sale');
            $t->string('brand', 80, true);
            $t->string('model', 120, true);
            $t->enum('item_condition', ['new', 'like_new', 'used', 'refurbished', 'for_parts'], 'used');
            $t->smallInt('quantity', true, false, 1);
            $t->string('trade_wanted', 255, true);
            $t->enum('shipping', ['none', 'pickup', 'delivery', 'both'], 'pickup');
            $t->string('warranty_text', 160, true);
            $t->index('brand');
        });

        $this->make('services', static function (Blueprint $t): void {
            $t->foreignId('listing_id', 'listings');
            $t->primary('listing_id');
            $t->enum('modality', ['onsite', 'remote', 'both'], 'onsite');
            $t->string('price_unit', 40, true);
            $t->string('availability_text', 255, true);
            $t->json('availability');
            $t->enum('coverage_type', ['commune', 'region', 'country', 'radius'], 'commune');
            $t->smallInt('coverage_radius_km', true, true);
            $t->json('coverage_communes');
            $t->tinyInt('experience_years', true, true);
            $t->json('certifications');
            $t->text('includes');
            $t->string('response_time', 60, true);
        });

        $this->make('requests', static function (Blueprint $t): void {
            $t->foreignId('listing_id', 'listings');
            $t->primary('listing_id');
            $t->enum('target_kind', ['product', 'service', 'property', 'job', 'other'], 'service');
            $t->enum('property_operation', ['buy', 'rent'], null, true);
            $t->decimal('budget_min', 14, 2);
            $t->decimal('budget_max', 14, 2);
            $t->enum('budget_currency', ['CLP', 'UF', 'USD'], 'CLP');
            $t->date('needed_by');
            $t->bool('date_flexible', 1);
            $t->enum('urgency', ['low', 'normal', 'high', 'urgent'], 'normal');
            $t->json('requirements');
            $t->enum('request_state', ['open', 'in_progress', 'fulfilled', 'cancelled'], 'open');
            $t->bigInt('accepted_quote_id', true, true);
            $t->index('target_kind', 'request_state');
            $t->index('urgency');
        });

        $this->make('properties', static function (Blueprint $t): void {
            $t->foreignId('listing_id', 'listings');
            $t->primary('listing_id');
            $t->enum('operation', ['sale', 'rent'], 'sale');
            $t->decimal('land_area', 12, 2);
            $t->decimal('built_area', 10, 2);
            $t->tinyInt('bedrooms', true, true);
            $t->tinyInt('bathrooms', true, true);
            $t->tinyInt('parking_spots', true, true);
            $t->tinyInt('storage_units', true, true);
            $t->bool('has_terrace', 0);
            $t->decimal('terrace_area', 8, 2);
            $t->bool('has_garden', 0);
            $t->bool('has_pool', 0);
            $t->enum('orientation', ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'], null, true);
            $t->smallInt('year_built', true, true);
            $t->tinyInt('floor_number', true, true);
            $t->tinyInt('total_floors', true, true);
            $t->decimal('common_expenses', 12, 2);
            $t->decimal('property_tax', 12, 2);
            $t->bool('furnished', 0);
            $t->enum('pets_allowed', ['yes', 'no', 'negotiable'], null, true);
            $t->date('available_from');
            $t->enum('condition_state', ['new', 'used', 'under_construction', 'to_renovate'], null, true);
            // Arriendo
            $t->decimal('deposit_months', 4, 1);
            $t->tinyInt('min_contract_months', true, true);
            // Terrenos
            $t->enum('topography', ['flat', 'slight_slope', 'slope', 'mixed'], null, true);
            $t->enum('road_access', ['paved', 'gravel', 'dirt', 'none'], null, true);
            $t->bool('has_water', 0);
            $t->bool('has_electricity', 0);
            $t->bool('has_sewage', 0);
            $t->bool('utilities_feasibility', 0);
            $t->string('rol_sii', 30, true);
            $t->index('operation', 'bedrooms');
            $t->index('built_area');
            $t->index('land_area');
        });

        $this->make('property_features', static function (Blueprint $t): void {
            $t->foreignId('listing_id', 'listings');
            $t->string('feature_key', 60);
            $t->dateTime('created_at');
            $t->primary('listing_id', 'feature_key');
            $t->index('feature_key');
        });

        $this->make('listing_promotions', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('listing_id', 'listings');
            $t->foreignId('user_id', 'users');
            $t->enum('kind', ['featured', 'promoted', 'sponsored'], 'featured');
            $t->dateTime('starts_at', false);
            $t->dateTime('ends_at', false);
            $t->int('credits_spent', true, false, 0);
            $t->enum('status', ['scheduled', 'active', 'ended', 'cancelled'], 'active');
            $t->dateTime('created_at');
            $t->index('listing_id', 'kind', 'status');
            $t->index('ends_at');
        });
    }
}
