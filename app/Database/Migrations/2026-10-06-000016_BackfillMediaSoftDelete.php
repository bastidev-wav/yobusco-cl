<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\YoMigration;

/**
 * Marca como borrados los medios cuyos archivos ya se eliminaron.
 *
 * Hasta ahora ImageService::deleteAsset() borraba los archivos y dejaba las rutas en null, pero el borrado lógico
 * (`deleted_at`) no se guardaba (el modelo no permite escribir esa columna). Esos medios no se sirven (no tienen archivos),
 * pero seguían contando como «vivos». Todo medio activo tiene `original_path`, así que un medio sin ruta es un medio
 * borrado. Solo cambia `deleted_at` de esas filas; no toca nada más.
 */
class BackfillMediaSoftDelete extends YoMigration
{
    protected function tableList(): array
    {
        return [];
    }

    public function up(): void
    {
        $this->db->query('UPDATE `media_assets` SET `deleted_at` = COALESCE(`moderated_at`, `created_at`, NOW()) WHERE `original_path` IS NULL AND `deleted_at` IS NULL');
    }

    public function down(): void
    {
        // Irreversible a propósito: no se puede saber qué filas ya estaban marcadas antes de la migración.
    }
}
