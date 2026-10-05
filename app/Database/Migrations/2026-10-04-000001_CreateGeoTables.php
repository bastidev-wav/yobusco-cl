<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Blueprint;
use App\Database\YoMigration;

/**
 * Regiones y comunas de Chile (base de la geolocalización).
 */
class CreateGeoTables extends YoMigration
{
    protected function tableList(): array
    {
        return ['regions', 'communes'];
    }

    public function up(): void
    {
        $this->make('regions', static function (Blueprint $t): void {
            $t->id();
            $t->string('code', 8);
            $t->string('name', 80);
            $t->string('slug', 80);
            $t->smallInt('position', true, false, 0);
            $t->unique('code');
            $t->unique('slug');
        });

        $this->make('communes', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('region_id', 'regions', false, 'RESTRICT');
            $t->string('name', 100);
            $t->string('slug', 120);
            $t->string('province', 100, true);
            $t->string('city', 100, true);
            $t->decimal('lat', 10, 7);
            $t->decimal('lng', 10, 7);
            $t->bool('is_major', 0);
            $t->unique('slug');
            $t->index('name');
            $t->index('city');
        });
    }
}
