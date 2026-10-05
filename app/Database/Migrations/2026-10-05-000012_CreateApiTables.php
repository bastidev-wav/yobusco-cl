<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Blueprint;
use App\Database\YoMigration;

/**
 * API pública (tokens personales) y webhooks salientes. Aditiva.
 */
class CreateApiTables extends YoMigration
{
    protected function tableList(): array
    {
        return ['api_tokens', 'webhook_endpoints', 'webhook_deliveries'];
    }

    public function up(): void
    {
        // Tokens personales: solo se guarda el hash SHA-256 (el token completo se muestra una única vez).
        $this->make('api_tokens', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->string('name', 80);
            $t->string('token_prefix', 16);                      // primeros caracteres, para reconocerlo en la lista
            $t->char('token_hash', 64);
            $t->enum('scope', ['read', 'write'], 'read');
            $t->dateTime('last_used_at');
            $t->string('last_used_ip', 45, true);
            $t->dateTime('expires_at');
            $t->dateTime('revoked_at');
            $t->timestamps();
            $t->unique('token_hash');
            $t->index('user_id', 'revoked_at');
        });

        $this->make('webhook_endpoints', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->string('url', 500);
            $t->text('secret_encrypted', false);                 // secreto de firma HMAC (cifrado)
            $t->json('events', false);                           // lista de eventos suscritos
            $t->bool('is_active', 1);
            $t->smallInt('consecutive_failures', true, false, 0);
            $t->smallInt('last_status', true, true);
            $t->dateTime('last_delivery_at');
            $t->dateTime('disabled_at');
            $t->timestamps();
            $t->index('user_id', 'is_active');
        });

        $this->make('webhook_deliveries', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('endpoint_id', 'webhook_endpoints');
            $t->char('event_uuid', 36);
            $t->string('event', 60);
            $t->mediumText('payload', false);
            $t->enum('status', ['pending', 'delivered', 'failed'], 'pending');
            $t->smallInt('attempts', true, false, 0);
            $t->smallInt('response_status', true, true);
            $t->string('response_excerpt', 255, true);
            $t->dateTime('delivered_at');
            $t->timestamps();
            $t->index('endpoint_id', 'created_at');
            $t->index('status', 'created_at');
        });
    }
}
