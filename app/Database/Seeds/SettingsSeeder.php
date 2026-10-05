<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Libraries\SettingDefinitions;

/**
 * Configuración general (tabla `settings`) con los valores por defecto.
 * No sobrescribe valores que ya fueron editados desde Administración.
 */
class SettingsSeeder extends BaseSeeder
{
    public function run(): void
    {
        $now   = date('Y-m-d H:i:s');
        $count = 0;

        foreach (SettingDefinitions::all() as $key => $def) {
            $row = $this->db->table('settings')->where('setting_key', $key)->get()->getRowArray();

            $meta = [
                'section'     => $def['section'],
                'type'        => $def['type'],
                'label'       => $def['label'],
                'description' => $def['description'] ?? null,
                'is_public'   => ($def['public'] ?? false) ? 1 : 0,
                'updated_at'  => $now,
            ];

            if ($row === null) {
                $value = $def['default'];
                $value = is_bool($value) ? ($value ? '1' : '0') : (is_array($value) ? json_encode($value) : (string) $value);

                $this->db->table('settings')->insert([...$meta, 'setting_key' => $key, 'value' => $value, 'created_at' => $now]);
                $count++;
            } else {
                $this->db->table('settings')->where('id', $row['id'])->update($meta);
            }
        }

        $this->report("SettingsSeeder: {$count} configuraciones nuevas.");
    }
}
