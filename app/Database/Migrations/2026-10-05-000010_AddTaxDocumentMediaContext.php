<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Permite guardar los PDF de documentos tributarios como archivos privados (`media_assets.context = tax_document`).
 * Aditiva: solo amplía el enum.
 */
class AddTaxDocumentMediaContext extends Migration
{
    public function up(): void
    {
        $this->db->query("ALTER TABLE `media_assets` MODIFY `context` ENUM('listing','avatar','logo','portfolio','chat','quote','verification','tax_document','other') NOT NULL DEFAULT 'listing'");
    }

    public function down(): void
    {
        $this->db->table('media_assets')->where('context', 'tax_document')->update(['context' => 'other']);
        $this->db->query("ALTER TABLE `media_assets` MODIFY `context` ENUM('listing','avatar','logo','portfolio','chat','quote','verification','other') NOT NULL DEFAULT 'listing'");
    }
}
