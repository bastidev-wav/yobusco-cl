<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Blueprint;
use App\Database\YoMigration;

/**
 * Plataforma: notificaciones, auditoría, moderación, configuración, analítica,
 * búsquedas, cola de trabajos, publicidad y perfiles profesionales/empresas.
 */
class CreatePlatformTables extends YoMigration
{
    protected function tableList(): array
    {
        return [
            'notifications', 'audit_logs', 'moderation_queue', 'moderation_appeals', 'blocked_image_hashes',
            'settings', 'analytics_events', 'search_logs', 'jobs', 'ads',
            'professional_profiles', 'business_profiles', 'business_branches', 'business_employees', 'portfolio_items',
        ];
    }

    public function up(): void
    {
        $this->make('notifications', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->string('type', 50);
            $t->string('title', 160);
            $t->string('body', 500, true);
            $t->string('url', 255, true);
            $t->json('data');
            $t->dateTime('read_at');
            $t->dateTime('emailed_at');
            $t->dateTime('created_at', false);
            $t->index('user_id', 'read_at');
            $t->index('user_id', 'created_at');
        });

        // Sin FK a users a propósito: la auditoría debe sobrevivir a la eliminación de cuentas.
        $this->make('audit_logs', static function (Blueprint $t): void {
            $t->id();
            $t->bigInt('actor_id', true, true);
            $t->string('actor_role', 30, true);
            $t->string('action', 80);
            $t->string('entity_type', 60, true);
            $t->bigInt('entity_id', true, true);
            $t->string('ip', 45, true);
            $t->string('user_agent', 255, true);
            $t->json('old_values');
            $t->json('new_values');
            $t->json('metadata');
            $t->dateTime('created_at', false);
            $t->index('action', 'created_at');
            $t->index('actor_id', 'created_at');
            $t->index('entity_type', 'entity_id');
        });

        $this->make('moderation_queue', static function (Blueprint $t): void {
            $t->id();
            $t->enum('item_type', ['listing', 'media', 'message', 'user', 'review', 'profile'], 'listing');
            $t->bigInt('item_id');
            $t->string('reason', 120);
            $t->enum('source', ['auto_text', 'auto_image', 'fraud', 'report', 'manual', 'appeal'], 'auto_text');
            $t->enum('severity', ['low', 'medium', 'high', 'critical'], 'medium');
            $t->decimal('score', 5, 2);
            $t->json('flags');
            $t->enum('status', ['pending', 'in_review', 'approved', 'rejected', 'escalated'], 'pending');
            $t->foreignId('assigned_to', 'users', true, 'SET NULL');
            $t->text('decision_note');
            $t->foreignId('decided_by', 'users', true, 'SET NULL');
            $t->dateTime('decided_at');
            $t->timestamps();
            $t->index('status', 'severity', 'created_at');
            $t->index('item_type', 'item_id');
        });

        $this->make('moderation_appeals', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->enum('item_type', ['listing', 'media', 'user'], 'listing');
            $t->bigInt('item_id');
            $t->foreignId('moderation_queue_id', 'moderation_queue', true, 'SET NULL');
            $t->text('message', false);
            $t->enum('status', ['pending', 'accepted', 'rejected'], 'pending');
            $t->text('response');
            $t->foreignId('decided_by', 'users', true, 'SET NULL');
            $t->dateTime('decided_at');
            $t->timestamps();
            $t->index('status', 'created_at');
            $t->index('item_type', 'item_id');
        });

        $this->make('blocked_image_hashes', static function (Blueprint $t): void {
            $t->id();
            $t->char('sha256', 64, true);
            $t->char('phash', 16, true);
            $t->string('reason', 190, true);
            $t->foreignId('created_by', 'users', true, 'SET NULL');
            $t->dateTime('created_at');
            $t->index('sha256');
            $t->index('phash');
        });

        $this->make('settings', static function (Blueprint $t): void {
            $t->id();
            $t->string('section', 40);
            $t->string('setting_key', 100);
            $t->text('value');
            $t->enum('type', ['string', 'int', 'bool', 'json', 'color', 'text', 'url', 'email'], 'string');
            $t->string('label', 160, true);
            $t->string('description', 255, true);
            $t->bool('is_public', 0);
            $t->bigInt('updated_by', true, true);
            $t->timestamps();
            $t->unique('setting_key');
            $t->index('section');
        });

        $this->make('analytics_events', static function (Blueprint $t): void {
            $t->id();
            $t->string('event', 40);
            $t->bigInt('user_id', true, true);
            $t->char('session_hash', 16, true);
            $t->bigInt('listing_id', true, true);
            $t->int('category_id', true, true);
            $t->int('commune_id', true, true);
            $t->decimal('value', 14, 2);
            $t->json('meta');
            $t->char('ip_hash', 16, true);
            $t->dateTime('created_at', false);
            $t->index('event', 'created_at');
            $t->index('listing_id', 'event');
            $t->index('category_id', 'created_at');
            $t->index('commune_id', 'created_at');
            $t->index('user_id', 'created_at');
        });

        $this->make('search_logs', static function (Blueprint $t): void {
            $t->id();
            $t->bigInt('user_id', true, true);
            $t->char('session_hash', 16, true);
            $t->string('query', 255);
            $t->string('normalized', 255);
            $t->json('filters');
            $t->json('intent');
            $t->int('results_count', true, false, 0);
            $t->int('category_id', true, true);
            $t->int('commune_id', true, true);
            $t->bool('converted_to_request', 0);
            $t->dateTime('created_at', false);
            $t->index('created_at');
            $t->index('results_count', 'created_at');
            $t->index('normalized');
        });

        $this->make('jobs', static function (Blueprint $t): void {
            $t->id();
            $t->string('queue', 40, false, 'default');
            $t->string('job_class', 190);
            $t->json('payload');
            $t->tinyInt('attempts', true, false, 0);
            $t->tinyInt('max_attempts', true, false, 3);
            $t->enum('status', ['pending', 'running', 'done', 'failed'], 'pending');
            $t->dateTime('available_at', false);
            $t->dateTime('reserved_at');
            $t->dateTime('finished_at');
            $t->text('last_error');
            $t->dateTime('created_at', false);
            $t->index('status', 'queue', 'available_at');
        });

        $this->make('ads', static function (Blueprint $t): void {
            $t->id();
            $t->string('title', 160);
            $t->string('advertiser', 160, true);
            $t->enum('slot', ['home_banner', 'search_inline', 'listing_sidebar'], 'home_banner');
            $t->foreignId('image_media_id', 'media_assets', true, 'SET NULL');
            $t->string('target_url', 255);
            $t->string('alt_text', 160, true);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->enum('status', ['draft', 'active', 'paused', 'ended'], 'draft');
            $t->int('impressions', true, false, 0);
            $t->int('clicks', true, false, 0);
            $t->foreignId('created_by', 'users', true, 'SET NULL');
            $t->timestamps();
            $t->index('slot', 'status');
        });

        $this->make('professional_profiles', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->string('slug', 120);
            $t->string('headline', 160, true);
            $t->text('about');
            $t->tinyInt('experience_years', true, true);
            $t->json('certifications');
            $t->json('languages');
            $t->json('specialties');
            $t->enum('coverage_type', ['commune', 'region', 'country', 'radius'], 'commune');
            $t->smallInt('coverage_radius_km', true, true);
            $t->json('coverage_communes');
            $t->decimal('rate_from', 12, 2);
            $t->string('website', 190, true);
            $t->json('social');
            $t->bool('is_public', 1);
            $t->int('impressions', true, false, 0);
            $t->int('leads_count', true, false, 0);
            $t->int('quotes_sent', true, false, 0);
            $t->int('quotes_accepted', true, false, 0);
            $t->int('conversions', true, false, 0);
            $t->timestamps();
            $t->unique('user_id');
            $t->unique('slug');
        });

        $this->make('business_profiles', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('owner_user_id', 'users');
            $t->string('slug', 120);
            $t->string('trade_name', 160);
            $t->string('legal_name', 190, true);
            $t->text('rut_enc');
            $t->char('rut_hash', 64, true);
            $t->foreignId('logo_media_id', 'media_assets', true, 'SET NULL');
            $t->text('description');
            $t->string('address_line', 255, true);
            $t->bool('show_address', 0);
            $t->foreignId('commune_id', 'communes', true, 'SET NULL');
            $t->string('phone', 20, true);
            $t->string('email', 190, true);
            $t->string('website', 190, true);
            $t->json('social');
            $t->bool('is_real_estate', 0);
            $t->enum('status', ['active', 'pending', 'suspended'], 'active');
            $t->int('impressions', true, false, 0);
            $t->int('leads_count', true, false, 0);
            $t->timestamps();
            $t->softDeletes();
            $t->unique('slug');
            $t->unique('rut_hash');
            $t->index('owner_user_id');
        });

        $this->make('business_branches', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('business_id', 'business_profiles');
            $t->string('name', 120);
            $t->string('address_line', 255, true);
            $t->foreignId('commune_id', 'communes', true, 'SET NULL');
            $t->string('phone', 20, true);
            $t->decimal('lat', 10, 7);
            $t->decimal('lng', 10, 7);
            $t->bool('is_main', 0);
            $t->timestamps();
        });

        $this->make('business_employees', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('business_id', 'business_profiles');
            $t->foreignId('user_id', 'users', true, 'SET NULL');
            $t->string('name', 120);
            $t->string('email', 190);
            $t->string('job_title', 120, true);
            $t->enum('status', ['invited', 'active', 'removed'], 'invited');
            $t->timestamps();
            $t->index('business_id', 'status');
        });

        $this->make('portfolio_items', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('professional_id', 'professional_profiles', true, 'CASCADE');
            $t->foreignId('business_id', 'business_profiles', true, 'CASCADE');
            $t->string('title', 160);
            $t->text('description');
            $t->foreignId('media_asset_id', 'media_assets');
            $t->string('url', 255, true);
            $t->int('position', true, false, 0);
            $t->dateTime('created_at');
        });
    }
}
