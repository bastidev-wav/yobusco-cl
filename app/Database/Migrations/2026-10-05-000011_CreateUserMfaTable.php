<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Blueprint;
use App\Database\YoMigration;

/**
 * Verificación en dos pasos (TOTP) por usuario. Aditiva.
 */
class CreateUserMfaTable extends YoMigration
{
    protected function tableList(): array
    {
        return ['user_mfa'];
    }

    public function up(): void
    {
        $this->make('user_mfa', static function (Blueprint $t): void {
            $t->foreignId('user_id', 'users');
            $t->primary('user_id');
            $t->text('secret_encrypted', false);               // secreto TOTP cifrado con la clave de la app
            $t->dateTime('enabled_at');                         // null = configuración iniciada pero sin confirmar
            $t->bigInt('last_used_step', true, true);                     // último periodo aceptado (anti reutilización de códigos)
            $t->json('recovery_codes');                         // hashes de los códigos de recuperación aún sin usar
            $t->timestamps();
        });
    }
}
