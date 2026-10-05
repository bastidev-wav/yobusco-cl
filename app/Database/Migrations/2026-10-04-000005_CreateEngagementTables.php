<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Blueprint;
use App\Database\YoMigration;

/**
 * Interacción entre usuarios: favoritos, chat, cotizaciones, operaciones,
 * reseñas y reportes.
 */
class CreateEngagementTables extends YoMigration
{
    protected function tableList(): array
    {
        return [
            'favorites', 'conversations', 'messages', 'quotes', 'quote_attachments',
            'deals', 'reviews', 'reports',
        ];
    }

    public function up(): void
    {
        $this->make('favorites', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->foreignId('listing_id', 'listings');
            $t->dateTime('created_at');
            $t->unique('user_id', 'listing_id');
        });

        $this->make('conversations', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('listing_id', 'listings', true, 'SET NULL');
            $t->foreignId('initiator_id', 'users');
            $t->foreignId('recipient_id', 'users');
            $t->enum('status', ['open', 'closed', 'blocked'], 'open');
            $t->bigInt('last_message_id', true, true);
            $t->dateTime('last_message_at');
            $t->string('last_message_preview', 160, true);
            $t->int('initiator_unread', true, false, 0);
            $t->int('recipient_unread', true, false, 0);
            $t->bool('initiator_archived', 0);
            $t->bool('recipient_archived', 0);
            $t->timestamps();
            $t->unique('listing_id', 'initiator_id', 'recipient_id');
            $t->index('initiator_id', 'last_message_at');
            $t->index('recipient_id', 'last_message_at');
        });

        $this->make('messages', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('conversation_id', 'conversations');
            $t->foreignId('sender_id', 'users');
            $t->enum('type', ['text', 'image', 'file', 'offer', 'quote', 'date', 'location', 'system'], 'text');
            $t->text('body');
            $t->foreignId('media_asset_id', 'media_assets', true, 'SET NULL');
            $t->json('payload');
            $t->json('flags');
            $t->dateTime('read_at');
            $t->dateTime('created_at', false);
            $t->softDeletes();
            $t->index('conversation_id', 'id');
        });

        $this->make('quotes', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('request_id', 'listings');
            $t->foreignId('professional_id', 'users');
            $t->foreignId('service_listing_id', 'listings', true, 'SET NULL');
            $t->decimal('price', 14, 2, false, 0);
            $t->enum('currency', ['CLP', 'UF', 'USD'], 'CLP');
            $t->text('description', false);
            $t->date('estimated_date');
            $t->string('duration_text', 100, true);
            $t->text('conditions');
            $t->json('included_services');
            $t->date('valid_until');
            $t->enum('status', ['sent', 'viewed', 'saved', 'accepted', 'rejected', 'withdrawn', 'expired'], 'sent');
            $t->bool('is_saved', 0);
            $t->decimal('match_score', 5, 2);
            $t->dateTime('viewed_at');
            $t->dateTime('responded_at');
            $t->string('reject_reason', 255, true);
            $t->timestamps();
            $t->unique('request_id', 'professional_id');
            $t->index('professional_id', 'status');
            $t->index('request_id', 'status');
        });

        $this->make('quote_attachments', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('quote_id', 'quotes');
            $t->foreignId('media_asset_id', 'media_assets');
            $t->dateTime('created_at');
        });

        $this->make('deals', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('listing_id', 'listings', true, 'SET NULL');
            $t->foreignId('quote_id', 'quotes', true, 'SET NULL');
            $t->foreignId('seller_id', 'users');
            $t->foreignId('buyer_id', 'users');
            $t->decimal('amount', 14, 2);
            $t->enum('currency', ['CLP', 'UF', 'USD'], 'CLP');
            $t->enum('status', ['open', 'completed', 'cancelled'], 'open');
            $t->dateTime('completed_at');
            $t->timestamps();
            $t->index('seller_id', 'status');
            $t->index('buyer_id', 'status');
        });

        $this->make('reviews', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('deal_id', 'deals');
            $t->foreignId('listing_id', 'listings', true, 'SET NULL');
            $t->foreignId('reviewer_id', 'users');
            $t->foreignId('reviewee_id', 'users');
            $t->tinyInt('rating', true, false, 5);
            $t->tinyInt('communication', true, true);
            $t->tinyInt('compliance', true, true);
            $t->tinyInt('quality', true, true);
            $t->tinyInt('price', true, true);
            $t->tinyInt('experience', true, true);
            $t->text('comment');
            $t->enum('status', ['published', 'pending', 'hidden'], 'published');
            $t->text('reply');
            $t->dateTime('replied_at');
            $t->timestamps();
            $t->unique('deal_id', 'reviewer_id');
            $t->index('reviewee_id', 'status');
        });

        $this->make('reports', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('reporter_id', 'users');
            $t->enum('target_type', ['listing', 'user', 'message', 'review', 'media', 'conversation'], 'listing');
            $t->bigInt('target_id');
            $t->enum('reason', ['spam', 'scam', 'prohibited', 'offensive', 'duplicate', 'wrong_category', 'sexual', 'violence', 'other'], 'other');
            $t->text('details');
            $t->enum('status', ['open', 'reviewing', 'resolved', 'dismissed'], 'open');
            $t->foreignId('resolved_by', 'users', true, 'SET NULL');
            $t->text('resolution_note');
            $t->dateTime('resolved_at');
            $t->timestamps();
            $t->index('target_type', 'target_id');
            $t->index('status', 'created_at');
            $t->index('reporter_id', 'target_type', 'target_id');
        });
    }
}
