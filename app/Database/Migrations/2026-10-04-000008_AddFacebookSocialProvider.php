<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Agrega "facebook" a los proveedores de login social. Es aditiva: conserva las cuentas ya vinculadas
 * (por ejemplo las creadas con Google) y mantiene "apple" en el enum por compatibilidad futura.
 */
class AddFacebookSocialProvider extends Migration
{
    public function up(): void
    {
        $this->db->query("ALTER TABLE `social_accounts` MODIFY `provider` ENUM('google','facebook','apple') NOT NULL DEFAULT 'google'");
    }

    public function down(): void
    {
        $this->db->table('social_accounts')->where('provider', 'facebook')->delete();
        $this->db->query("ALTER TABLE `social_accounts` MODIFY `provider` ENUM('google','apple') NOT NULL DEFAULT 'google'");
    }
}
