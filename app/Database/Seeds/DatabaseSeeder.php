<?php

declare(strict_types=1);

namespace App\Database\Seeds;


/**
 * Seeder principal: datos base obligatorios (idempotente).
 * Los datos de demostración se cargan aparte: `php spark db:seed DemoSeeder`.
 */
class DatabaseSeeder extends BaseSeeder
{
    public function run(): void
    {
        $this->call(GeoSeeder::class);
        $this->call(RolePermissionSeeder::class);
        $this->call(CategorySeeder::class);
        $this->call(PlanSeeder::class);
        $this->call(SettingsSeeder::class);
    }
}
