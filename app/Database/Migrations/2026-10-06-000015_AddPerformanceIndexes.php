<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\YoMigration;

/**
 * Índices de rendimiento sobre `listings`, medidos con 150.000 publicaciones (scripts/perf):
 *
 *  - `promoted_until` y `sponsored_until`: el listado de destacados filtra por (featured OR promoted OR sponsored); con un
 *    índice en cada columna el optimizador los une (index_merge) y revisa ~5.000 filas en vez de recorrer ~100.000.
 *  - `listings_visible_idx` (status, deleted_at, expires_at, type, category_id, commune_id): índice de COBERTURA para contar
 *    publicaciones visibles por tipo, categoría o comuna sin leer la tabla (conteos de búsquedas, categorías y mantención).
 *
 * Aditiva: no cambia datos ni borra índices.
 */
class AddPerformanceIndexes extends YoMigration
{
    protected function tableList(): array
    {
        return [];
    }

    public function up(): void
    {
        $this->db->query('ALTER TABLE `listings`
            ADD INDEX `listings_promoted_until_idx` (`promoted_until`),
            ADD INDEX `listings_sponsored_until_idx` (`sponsored_until`),
            ADD INDEX `listings_visible_idx` (`status`, `deleted_at`, `expires_at`, `type`, `category_id`, `commune_id`)');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE `listings`
            DROP INDEX `listings_promoted_until_idx`,
            DROP INDEX `listings_sponsored_until_idx`,
            DROP INDEX `listings_visible_idx`');
    }
}
