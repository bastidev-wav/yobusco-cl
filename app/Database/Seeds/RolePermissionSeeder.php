<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Enums\RoleCode;
use Config\Roles;

/**
 * Roles, permisos y su asignación (fuente: Config\Roles).
 */
class RolePermissionSeeder extends BaseSeeder
{
    public function run(): void
    {
        $config = config(Roles::class);
        $now    = date('Y-m-d H:i:s');

        $descriptions = [
            'USER'         => 'Usuario registrado: publica, busca, compra y contacta.',
            'PROFESSIONAL' => 'Ofrece servicios y envía cotizaciones a solicitudes.',
            'BUSINESS'     => 'Empresa con perfil comercial, sucursales y equipo.',
            'REAL_ESTATE'  => 'Inmobiliaria o corredor de propiedades.',
            'MODERATOR'    => 'Revisa contenido, reportes y apelaciones.',
            'ADMIN'        => 'Administra la plataforma.',
            'SUPER_ADMIN'  => 'Control total, incluido asignar administradores.',
        ];

        foreach (RoleCode::cases() as $role) {
            $existing = $this->db->table('roles')->where('code', $role->value)->get()->getRowArray();
            $data     = [
                'name'        => $role->label(),
                'description' => $descriptions[$role->value] ?? null,
                'is_staff'    => $role->isStaff() ? 1 : 0,
                'level'       => $role->level(),
                'updated_at'  => $now,
            ];

            if ($existing === null) {
                $this->db->table('roles')->insert([...$data, 'code' => $role->value, 'created_at' => $now]);
            } else {
                $this->db->table('roles')->where('id', $existing['id'])->update($data);
            }
        }

        foreach ($config->permissions as $code => [$group, $name]) {
            $existing = $this->db->table('permissions')->where('code', $code)->get()->getRowArray();
            $data     = ['name' => $name, 'group_name' => $group];

            if ($existing === null) {
                $this->db->table('permissions')->insert([...$data, 'code' => $code]);
            } else {
                $this->db->table('permissions')->where('id', $existing['id'])->update($data);
            }
        }

        $roleIds = array_column($this->db->table('roles')->get()->getResultArray(), 'id', 'code');
        $permIds = array_column($this->db->table('permissions')->get()->getResultArray(), 'id', 'code');
        $allCodes = array_keys($permIds);

        $this->db->table('role_permissions')->truncate();

        foreach ($config->grants() as $roleCode => $rule) {
            $codes = $rule['grants'] === '*' ? $allCodes : $rule['grants'];
            $codes = array_values(array_diff($codes, $rule['except'] ?? []));

            foreach (array_unique($codes) as $code) {
                $this->db->table('role_permissions')->insert([
                    'role_id'       => $roleIds[$roleCode],
                    'permission_id' => $permIds[$code],
                ]);
            }
        }

        $this->report('RolePermissionSeeder: ' . count($roleIds) . ' roles, ' . count($permIds) . " permisos.");
    }
}
