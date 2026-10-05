<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Blueprint;
use App\Database\YoMigration;

/**
 * Identidad: roles, permisos, usuarios, perfiles, direcciones, verificaciones,
 * sesiones persistentes, intentos de login, consentimientos y bloqueos.
 */
class CreateAuthTables extends YoMigration
{
    protected function tableList(): array
    {
        return [
            'roles', 'permissions', 'role_permissions', 'users', 'media_assets', 'user_profiles',
            'user_addresses', 'user_verifications', 'social_accounts', 'remember_tokens',
            'login_attempts', 'user_consents', 'user_blocks',
        ];
    }

    public function up(): void
    {
        $this->make('roles', static function (Blueprint $t): void {
            $t->id();
            $t->string('code', 30);
            $t->string('name', 80);
            $t->string('description', 255, true);
            $t->bool('is_staff', 0);
            $t->smallInt('level', true, false, 0);
            $t->timestamps();
            $t->unique('code');
        });

        $this->make('permissions', static function (Blueprint $t): void {
            $t->id();
            $t->string('code', 80);
            $t->string('name', 120);
            $t->string('group_name', 60);
            $t->string('description', 255, true);
            $t->unique('code');
            $t->index('group_name');
        });

        $this->make('role_permissions', static function (Blueprint $t): void {
            $t->foreignId('role_id', 'roles');
            $t->foreignId('permission_id', 'permissions');
            $t->primary('role_id', 'permission_id');
        });

        $this->make('users', static function (Blueprint $t): void {
            $t->id();
            $t->uuid();
            $t->foreignId('role_id', 'roles', false, 'RESTRICT');
            $t->string('email', 190);
            $t->dateTime('email_verified_at');
            $t->string('phone', 20, true);
            $t->dateTime('phone_verified_at');
            $t->string('password_hash', 255, true);
            $t->dateTime('password_changed_at');
            $t->string('first_name', 80);
            $t->string('last_name', 80);
            $t->enum('status', ['active', 'suspended', 'banned', 'pending_deletion', 'deleted'], 'active');
            $t->text('rut_enc');
            $t->char('rut_hash', 64, true);
            $t->dateTime('identity_verified_at');
            $t->dateTime('business_verified_at');
            $t->dateTime('terms_accepted_at');
            $t->dateTime('privacy_accepted_at');
            $t->bool('marketing_opt_in', 0);
            $t->string('suspended_reason', 255, true);
            $t->dateTime('last_login_at');
            $t->string('last_login_ip', 45, true);
            $t->dateTime('deletion_requested_at');
            $t->timestamps();
            $t->softDeletes();
            $t->unique('email');
            $t->unique('phone');
            $t->unique('rut_hash');
            $t->index('status');
            $t->index('created_at');
        });

        $this->make('media_assets', static function (Blueprint $t): void {
            $t->id();
            $t->uuid();
            $t->foreignId('owner_user_id', 'users');
            $t->enum('kind', ['image', 'file'], 'image');
            $t->enum('context', ['listing', 'avatar', 'logo', 'portfolio', 'chat', 'quote', 'verification', 'other'], 'listing');
            $t->string('original_name', 255, true);
            $t->string('mime', 100);
            $t->string('extension', 10);
            $t->bigInt('bytes', true, false, 0);
            $t->int('width', true, true);
            $t->int('height', true, true);
            $t->char('sha256', 64);
            $t->char('phash', 16, true);
            $t->string('disk', 20, false, 'local');
            $t->string('original_path', 255, true);
            $t->string('large_path', 255, true);
            $t->string('medium_path', 255, true);
            $t->string('thumb_path', 255, true);
            $t->string('variant_format', 10, true);
            $t->enum('moderation_status', ['pending', 'safe', 'suspicious', 'blocked', 'manual_review'], 'pending');
            $t->decimal('moderation_score', 5, 2, true);
            $t->json('moderation_flags');
            $t->dateTime('moderated_at');
            $t->foreignId('moderated_by', null, true);
            $t->dateTime('created_at');
            $t->softDeletes();
            $t->index('sha256');
            $t->index('phash');
            $t->index('moderation_status');
            $t->index('owner_user_id', 'context');
        });

        $this->make('user_profiles', static function (Blueprint $t): void {
            $t->foreignId('user_id', 'users');
            $t->primary('user_id');
            $t->enum('display_name_mode', ['full', 'first_initial', 'alias'], 'full');
            $t->string('alias', 60, true);
            $t->text('bio');
            $t->foreignId('avatar_media_id', 'media_assets', true, 'SET NULL');
            $t->date('birth_date');
            $t->string('website', 190, true);
            $t->foreignId('commune_id', 'communes', true, 'SET NULL');
            $t->bool('show_phone', 0);
            $t->bool('show_email', 0);
            $t->bool('show_commune', 1);
            $t->bool('show_rating', 1);
            $t->bool('show_member_since', 1);
            $t->bool('notify_email_messages', 1);
            $t->bool('notify_email_quotes', 1);
            $t->bool('notify_email_matches', 1);
            $t->bool('notify_email_marketing', 0);
            $t->json('preferences');
            $t->tinyInt('profile_completion', true, false, 0);
            $t->decimal('rating_avg', 3, 2, false, 0);
            $t->int('rating_count', true, false, 0);
            $t->int('deals_completed', true, false, 0);
            $t->timestamps();
        });

        $this->make('user_addresses', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->string('label', 40, false, 'Casa');
            $t->string('street', 160);
            $t->string('number', 20, true);
            $t->string('apartment', 20, true);
            $t->foreignId('commune_id', 'communes', true, 'SET NULL');
            $t->string('city', 100, true);
            $t->foreignId('region_id', 'regions', true, 'SET NULL');
            $t->string('postal_code', 12, true);
            $t->decimal('lat', 10, 7);
            $t->decimal('lng', 10, 7);
            $t->bool('is_default', 0);
            $t->bool('is_billing', 0);
            $t->timestamps();
            $t->softDeletes();
        });

        $this->make('user_verifications', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->enum('type', ['email', 'phone', 'identity', 'business', 'password_reset'], 'email');
            $t->string('target', 190, true);
            $t->char('token_hash', 64, true);
            $t->char('code_hash', 64, true);
            $t->tinyInt('attempts', true, false, 0);
            $t->enum('status', ['pending', 'verified', 'expired', 'rejected', 'cancelled'], 'pending');
            $t->dateTime('expires_at');
            $t->dateTime('verified_at');
            $t->foreignId('evidence_media_id', 'media_assets', true, 'SET NULL');
            $t->text('notes');
            $t->foreignId('reviewed_by', 'users', true, 'SET NULL');
            $t->dateTime('reviewed_at');
            $t->string('ip', 45, true);
            $t->dateTime('created_at');
            $t->index('user_id', 'type', 'status');
            $t->index('token_hash');
        });

        $this->make('social_accounts', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->enum('provider', ['google', 'apple'], 'google');
            $t->string('provider_user_id', 190);
            $t->string('email', 190, true);
            $t->dateTime('created_at');
            $t->unique('provider', 'provider_user_id');
        });

        $this->make('remember_tokens', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->char('selector', 24);
            $t->char('validator_hash', 64);
            $t->string('user_agent', 255, true);
            $t->string('ip', 45, true);
            $t->dateTime('expires_at', false);
            $t->dateTime('last_used_at');
            $t->dateTime('created_at');
            $t->unique('selector');
            $t->index('expires_at');
        });

        $this->make('login_attempts', static function (Blueprint $t): void {
            $t->id();
            $t->string('identifier', 190);
            $t->string('ip', 45);
            $t->bool('success', 0);
            $t->string('user_agent', 255, true);
            $t->dateTime('created_at', false);
            $t->index('identifier', 'created_at');
            $t->index('ip', 'created_at');
        });

        $this->make('user_consents', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users', true, 'CASCADE');
            $t->string('consent_type', 40);
            $t->string('version', 20);
            $t->bool('granted', 1);
            $t->string('ip', 45, true);
            $t->string('user_agent', 255, true);
            $t->dateTime('created_at', false);
            $t->index('user_id', 'consent_type');
        });

        $this->make('user_blocks', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->foreignId('blocked_user_id', 'users');
            $t->string('reason', 190, true);
            $t->dateTime('created_at');
            $t->unique('user_id', 'blocked_user_id');
        });
    }
}
