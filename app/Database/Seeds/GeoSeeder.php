<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Database\Seeds\Support\ChileGeo;
use App\Libraries\Text;

/**
 * Regiones y las 346 comunas de Chile (con provincia y coordenadas de la capital comunal).
 *
 * Es idempotente y segura sobre una base con datos: no cambia los ids existentes (las publicaciones
 * los referencian); solo agrega las comunas que faltan y completa la provincia de las que ya estaban.
 */
class GeoSeeder extends BaseSeeder
{
    /** Nombre oficial de la comuna => nombre antiguo/usado en versiones previas del catálogo. */
    private const LEGACY_NAMES = [
        'Aysén' => 'Puerto Aysén', 'Cisnes' => 'Puerto Cisnes', 'Natales' => 'Puerto Natales', 'Cabo de Hornos' => 'Puerto Williams',
    ];

    /** Localidad por la que la gente busca la comuna (se guarda en `city`). */
    private const LOCALITY = [
        'Aysén' => 'Puerto Aysén', 'Cisnes' => 'Puerto Cisnes', 'Natales' => 'Puerto Natales', 'Cabo de Hornos' => 'Puerto Williams',
        'Río Ibáñez' => 'Puerto Ibáñez', 'Guaitecas' => 'Melinka', 'Timaukel' => 'Cameron', 'Primavera' => 'Cerro Sombrero', 'Torres del Paine' => 'Villa Cerro Castillo',
        'Antártica' => 'Villa Las Estrellas', 'Hualaihué' => 'Hornopirén', 'Puyehue' => 'Entre Lagos', 'Alto Biobío' => 'Ralco', 'General Lagos' => 'Visviri',
        'O\'Higgins' => 'Villa O\'Higgins', 'Tortel' => 'Caleta Tortel', 'Lago Verde' => 'Villa Lago Verde',
    ];

    public function run(): void
    {
        $regions = [
            // código, nombre
            ['XV', 'Arica y Parinacota'], ['I', 'Tarapacá'], ['II', 'Antofagasta'], ['III', 'Atacama'],
            ['IV', 'Coquimbo'], ['V', 'Valparaíso'], ['RM', 'Metropolitana de Santiago'],
            ['VI', "Libertador General Bernardo O'Higgins"], ['VII', 'Maule'], ['XVI', 'Ñuble'],
            ['VIII', 'Biobío'], ['IX', 'La Araucanía'], ['XIV', 'Los Ríos'], ['X', 'Los Lagos'],
            ['XI', 'Aysén'], ['XII', 'Magallanes y de la Antártica Chilena'],
        ];

        $regionIds = [];
        foreach ($regions as $i => [$code, $name]) {
            $row = $this->db->table('regions')->where('code', $code)->get()->getRowArray();
            if ($row === null) {
                $this->db->table('regions')->insert(['code' => $code, 'name' => $name, 'slug' => Text::slug($name), 'position' => $i + 1]);
                $regionIds[$code] = (int) $this->db->insertID();
            } else {
                $regionIds[$code] = (int) $row['id'];
            }
        }

        $inserted = $updated = 0;

        foreach (ChileGeo::communes() as $regionCode => $provinces) {
            foreach ($provinces as $province => $list) {
                foreach ($list as [$name, $lat, $lng]) {
                    $slug = Text::slug($name, 120);
                    $row  = $this->db->table('communes')->where('slug', $slug)->get()->getRowArray();

                    // Comuna que antes se llamaba distinto (mismo id): se renombra al nombre oficial.
                    if ($row === null && isset(self::LEGACY_NAMES[$name])) {
                        $row = $this->db->table('communes')->where('slug', Text::slug(self::LEGACY_NAMES[$name], 120))->get()->getRowArray();
                        if ($row !== null) {
                            $this->db->table('communes')->where('id', $row['id'])->update(['name' => $name, 'slug' => $slug]);
                        }
                    }

                    if ($row !== null) {
                        $changes = [];
                        if (empty($row['province'])) {
                            $changes['province'] = $province;
                        }
                        if ((int) $row['region_id'] !== $regionIds[$regionCode]) {
                            $changes['region_id'] = $regionIds[$regionCode];
                        }
                        if (isset(self::LOCALITY[$name]) && $row['city'] !== self::LOCALITY[$name]) {
                            $changes['city'] = self::LOCALITY[$name];
                        } elseif (empty($row['city']) || ($row['city'] !== $name && mb_strtolower((string) $row['city']) === mb_strtolower($name))) {
                            // Corrige localidades cargadas a mano con otra capitalización ("tucapel" => "Tucapel").
                            $changes['city'] = $name;
                        }
                        if ($changes !== []) {
                            $this->db->table('communes')->where('id', $row['id'])->update($changes);
                            $updated++;
                        }

                        continue;
                    }

                    $this->db->table('communes')->insert([
                        'region_id' => $regionIds[$regionCode],
                        'name'      => $name,
                        'slug'      => $slug,
                        'province'  => $province,
                        // El Gran Santiago se agrupa bajo una misma "ciudad" para búsquedas por zona.
                        'city'      => self::LOCALITY[$name] ?? ($regionCode === 'RM' && $province === 'Santiago' ? 'Santiago' : $name),
                        'lat'       => $lat,
                        'lng'       => $lng,
                        'is_major'  => in_array($name, ChileGeo::MAJOR, true) ? 1 : 0,
                    ]);
                    $inserted++;
                }
            }
        }

        // La caché del catálogo geográfico se renueva para que los selectores vean las comunas nuevas.
        try {
            cache()->delete('yb_communes');
        } catch (\Throwable) {
        }

        $total = $this->db->table('communes')->countAllResults();
        $this->report("GeoSeeder: {$inserted} comunas nuevas, {$updated} actualizadas. Total en catálogo: {$total}.");
    }
}
