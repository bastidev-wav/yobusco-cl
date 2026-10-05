<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Blueprint;
use App\Database\YoMigration;

/**
 * Categorías y subcategorías administrables (nada hardcodeado en HTML).
 */
class CreateCatalogTables extends YoMigration
{
    protected function tableList(): array
    {
        return ['categories', 'subcategories'];
    }

    public function up(): void
    {
        $this->make('categories', static function (Blueprint $t): void {
            $t->id();
            $t->string('slug', 80);
            $t->string('name', 100);
            $t->string('description', 255, true);
            $t->string('icon', 60, false, 'fa-solid fa-tag');
            $t->json('listing_types');
            $t->int('position', true, false, 0);
            $t->bool('is_active', 1);
            $t->bool('show_in_home', 1);
            $t->string('seo_title', 160, true);
            $t->string('seo_description', 300, true);
            $t->timestamps();
            $t->unique('slug');
            $t->index('is_active', 'position');
        });

        $this->make('subcategories', static function (Blueprint $t): void {
            $t->id();
            $t->foreignId('category_id', 'categories');
            $t->foreignId('parent_id', 'subcategories', true, 'CASCADE');
            $t->string('slug', 80);
            $t->string('name', 100);
            $t->string('description', 255, true);
            $t->string('icon', 60, true);
            $t->json('listing_types');
            $t->int('position', true, false, 0);
            $t->bool('is_active', 1);
            $t->string('seo_title', 160, true);
            $t->string('seo_description', 300, true);
            $t->timestamps();
            $t->unique('category_id', 'slug');
            $t->index('is_active', 'position');
        });
    }
}
