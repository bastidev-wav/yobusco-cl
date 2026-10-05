<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Blueprint;
use App\Database\YoMigration;

/**
 * Uso del asistente con IA (para límites diarios y control de costos). No guarda el contenido de los textos.
 */
class CreateAiUsageTable extends YoMigration
{
    protected function tableList(): array
    {
        return ['ai_usage'];
    }

    public function up(): void
    {
        $this->make('ai_usage', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id', 'users');
            $t->string('feature', 40);
            $t->string('model', 80);
            $t->int('input_tokens', true, false, 0);
            $t->int('output_tokens', true, false, 0);
            $t->enum('status', ['ok', 'error'], 'ok');
            $t->dateTime('created_at');
            $t->index('user_id', 'created_at');
            $t->index('created_at');
        });
    }
}
