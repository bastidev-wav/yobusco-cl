<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use Config\Features;

/**
 * Planes SaaS, sus features (límites configurables) y paquetes de créditos.
 *
 * Principio: el plan GRATIS permite que exista actividad; los planes pagos venden
 * visibilidad, herramientas, confianza, automatización, estadísticas y capacidad.
 */
class PlanSeeder extends BaseSeeder
{
    public function run(): void
    {
        $features = config(Features::class);
        $now      = date('Y-m-d H:i:s');

        $plans = [
            // code => [nombre, tagline, descripción, precio mensual, anual, custom, popular, audiencia, posición]
            'free' => ['Gratis', 'Para empezar y dar vida a tu actividad', 'Publica hasta 3 avisos activos, envía cotizaciones y conversa con otros usuarios sin costo.', 0, null, false, false, 'all', 10],
            'plus' => ['Plus', 'Más avisos y más fotos', 'Hasta 20 publicaciones activas, aviso de solicitudes que coinciden con lo que ofreces y estadísticas básicas.', 4990, 49900, false, false, 'all', 20],
            'pro' => ['PRO', 'Publicaciones ilimitadas y visibilidad', 'Publicaciones ilimitadas, créditos mensuales, estadísticas avanzadas, descuentos en promociones y asistente con IA.', 9990, 99900, false, true, 'professional', 30],
            'empresa' => ['Empresa', 'Herramientas para tu negocio', 'Perfil de empresa con sucursales y equipo, campañas de visibilidad, soporte prioritario y más capacidad.', 24990, 249900, false, false, 'business', 40],
            'business_plus' => ['Business+', 'A la medida de tu organización', 'Plan personalizado para inmobiliarias y empresas con alto volumen: integraciones, API y atención dedicada.', 0, null, true, false, 'business', 50],
        ];

        $planCount = 0;
        foreach ($plans as $code => [$name, $tagline, $desc, $monthly, $yearly, $custom, $popular, $audience, $pos]) {
            $row  = $this->db->table('plans')->where('code', $code)->get()->getRowArray();
            $data = [
                'name' => $name, 'tagline' => $tagline, 'description' => $desc,
                'price_monthly' => $monthly, 'price_yearly' => $yearly, 'currency' => 'CLP',
                'is_custom_price' => $custom ? 1 : 0, 'is_popular' => $popular ? 1 : 0,
                'is_public' => 1, 'is_active' => 1, 'audience' => $audience, 'position' => $pos,
                'updated_at' => $now,
            ];

            if ($row === null) {
                $this->db->table('plans')->insert([...$data, 'code' => $code, 'created_at' => $now]);
                $planId = (int) $this->db->insertID();
                $planCount++;
            } else {
                $planId = (int) $row['id'];
                // No se pisan precios ya editados por el administrador: solo se completan features faltantes.
            }

            foreach ($features->planDefaults[$code] as $key => $value) {
                $exists = $this->db->table('plan_features')->where(['plan_id' => $planId, 'feature_key' => $key])->countAllResults();
                if ($exists === 0) {
                    $this->db->table('plan_features')->insert([
                        'plan_id'       => $planId,
                        'feature_key'   => $key,
                        'feature_value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value,
                    ]);
                }
            }
        }

        $packages = [
            // nombre, créditos, bonus, precio CLP, etiqueta promo
            ['Inicio', 10, 0, 2990, null],
            ['Impulso', 30, 5, 7990, 'Más elegido'],
            ['Vitrina', 100, 20, 22990, null],
            ['Campaña', 300, 100, 59990, 'Mejor precio'],
        ];

        $pkgCount = 0;
        foreach ($packages as $i => [$name, $credits, $bonus, $price, $label]) {
            if ($this->db->table('credit_packages')->where('name', $name)->countAllResults() > 0) {
                continue;
            }

            $this->db->table('credit_packages')->insert([
                'name' => $name, 'credits' => $credits, 'bonus_credits' => $bonus, 'price_clp' => $price,
                'is_active' => 1, 'promo_label' => $label, 'position' => ($i + 1) * 10,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $pkgCount++;
        }

        $this->report("PlanSeeder: {$planCount} planes nuevos, {$pkgCount} paquetes de créditos nuevos.");
    }
}
