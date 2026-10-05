<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Libraries\Text;

/**
 * Categorías y subcategorías iniciales. Son administrables desde el panel
 * (crear, editar, ordenar, activar/desactivar, SEO); aquí solo se siembran.
 */
class CategorySeeder extends BaseSeeder
{
    public function run(): void
    {
        $now = date('Y-m-d H:i:s');

        // slug => [nombre, icono, tipos, descripción, SEO title, SEO description, subcategorías]
        $tree = [
            'productos' => [
                'Productos', 'fa-solid fa-box-open', ['PRODUCT'],
                'Compra, vende o permuta casi cualquier cosa en todo Chile.',
                'Compra y vende productos en Chile | YoBusco',
                'Encuentra productos nuevos y usados cerca de ti: tecnología, hogar, deportes y más. Publica gratis en YoBusco.',
                [
                    ['electronica', 'Electrónica y audio', 'fa-solid fa-headphones'],
                    ['computacion', 'Computación', 'fa-solid fa-laptop'],
                    ['celulares', 'Celulares y tablets', 'fa-solid fa-mobile-screen'],
                    ['camaras', 'Cámaras y fotografía', 'fa-solid fa-camera'],
                    ['videojuegos', 'Videojuegos y consolas', 'fa-solid fa-gamepad'],
                    ['hogar', 'Hogar y muebles', 'fa-solid fa-couch'],
                    ['electrodomesticos', 'Electrodomésticos', 'fa-solid fa-blender'],
                    ['ropa', 'Ropa y accesorios', 'fa-solid fa-shirt'],
                    ['deportes', 'Deportes y fitness', 'fa-solid fa-dumbbell'],
                    ['bebes-ninos', 'Bebés y niños', 'fa-solid fa-baby-carriage'],
                    ['herramientas', 'Herramientas y construcción', 'fa-solid fa-hammer'],
                    ['musica', 'Música e instrumentos', 'fa-solid fa-guitar'],
                    ['libros', 'Libros y coleccionables', 'fa-solid fa-book'],
                    ['mascotas', 'Mascotas', 'fa-solid fa-paw'],
                    ['jardin', 'Jardín y exteriores', 'fa-solid fa-seedling'],
                    ['otros-productos', 'Otros productos', 'fa-solid fa-ellipsis'],
                ],
            ],
            'servicios' => [
                'Servicios', 'fa-solid fa-screwdriver-wrench', ['SERVICE', 'REQUEST'],
                'Profesionales y técnicos para lo que necesites, o recibe cotizaciones por tu solicitud.',
                'Servicios y profesionales en Chile | YoBusco',
                'Encuentra fotógrafos, técnicos, diseñadores, abogados y más. Pide cotizaciones gratis y compara propuestas en YoBusco.',
                [
                    ['fotografia', 'Fotografía', 'fa-solid fa-camera-retro'],
                    ['video', 'Video y audiovisual', 'fa-solid fa-video'],
                    ['programacion', 'Programación y tecnología', 'fa-solid fa-code'],
                    ['diseno', 'Diseño gráfico y web', 'fa-solid fa-pen-ruler'],
                    ['marketing', 'Marketing y redes sociales', 'fa-solid fa-bullhorn'],
                    ['tecnicos', 'Técnicos y reparaciones', 'fa-solid fa-screwdriver'],
                    ['electricidad', 'Electricistas', 'fa-solid fa-bolt'],
                    ['gasfiteria', 'Gasfitería', 'fa-solid fa-faucet-drip'],
                    ['construccion', 'Construcción y remodelación', 'fa-solid fa-helmet-safety'],
                    ['sonido-iluminacion', 'Sonido e iluminación', 'fa-solid fa-volume-high'],
                    ['eventos', 'Eventos y banquetería', 'fa-solid fa-champagne-glasses'],
                    ['musica-espectaculos', 'Música y espectáculos', 'fa-solid fa-music'],
                    ['transporte', 'Transporte y fletes', 'fa-solid fa-truck'],
                    ['clases', 'Clases y educación', 'fa-solid fa-chalkboard-user'],
                    ['legal', 'Abogados', 'fa-solid fa-scale-balanced'],
                    ['contabilidad', 'Contadores y finanzas', 'fa-solid fa-calculator'],
                    ['salud-bienestar', 'Salud y bienestar', 'fa-solid fa-heart-pulse'],
                    ['limpieza', 'Limpieza', 'fa-solid fa-broom'],
                    ['jardineria', 'Jardinería', 'fa-solid fa-leaf'],
                    ['otros-servicios', 'Otros servicios', 'fa-solid fa-ellipsis'],
                ],
            ],
            'propiedades' => [
                'Propiedades', 'fa-solid fa-house', ['PROPERTY_SALE', 'PROPERTY_RENT', 'REQUEST'],
                'Casas, departamentos, terrenos y locales en venta y arriendo. O publica qué propiedad buscas.',
                'Propiedades en venta y arriendo en Chile | YoBusco',
                'Encuentra casas, departamentos, parcelas, oficinas y más en venta o arriendo. Publica qué propiedad buscas y recibe ofertas.',
                [
                    ['casas', 'Casas', 'fa-solid fa-house-chimney', ['PROPERTY_SALE', 'PROPERTY_RENT']],
                    ['departamentos', 'Departamentos', 'fa-solid fa-building', ['PROPERTY_SALE', 'PROPERTY_RENT']],
                    ['piezas', 'Piezas', 'fa-solid fa-bed', ['PROPERTY_RENT']],
                    ['parcelas', 'Parcelas', 'fa-solid fa-tree', ['PROPERTY_SALE']],
                    ['terrenos', 'Terrenos', 'fa-solid fa-mountain-sun', ['PROPERTY_SALE']],
                    ['sitios', 'Sitios', 'fa-solid fa-vector-square', ['PROPERTY_SALE']],
                    ['oficinas', 'Oficinas', 'fa-solid fa-briefcase', ['PROPERTY_SALE', 'PROPERTY_RENT']],
                    ['locales-comerciales', 'Locales comerciales', 'fa-solid fa-shop', ['PROPERTY_SALE', 'PROPERTY_RENT']],
                    ['bodegas', 'Bodegas', 'fa-solid fa-warehouse', ['PROPERTY_SALE', 'PROPERTY_RENT']],
                    ['estacionamientos', 'Estacionamientos', 'fa-solid fa-square-parking', ['PROPERTY_SALE', 'PROPERTY_RENT']],
                    ['propiedades-industriales', 'Propiedades industriales', 'fa-solid fa-industry', ['PROPERTY_SALE']],
                    ['propiedades-temporales', 'Propiedades temporales', 'fa-solid fa-umbrella-beach', ['PROPERTY_RENT']],
                ],
            ],
            'trabajos' => [
                'Trabajo', 'fa-solid fa-briefcase', ['JOB'],
                'Ofertas de empleo, prácticas y trabajos freelance.',
                'Ofertas de trabajo en Chile | YoBusco',
                'Encuentra empleo o publica una oferta de trabajo. Cargos de jornada completa, part-time, prácticas y freelance.',
                [
                    ['administracion', 'Administración y oficina', 'fa-solid fa-folder-open'],
                    ['ventas', 'Ventas y atención al cliente', 'fa-solid fa-headset'],
                    ['tecnologia', 'Tecnología', 'fa-solid fa-microchip'],
                    ['construccion-oficios', 'Construcción y oficios', 'fa-solid fa-helmet-safety'],
                    ['salud', 'Salud', 'fa-solid fa-user-doctor'],
                    ['educacion', 'Educación', 'fa-solid fa-graduation-cap'],
                    ['gastronomia', 'Gastronomía y turismo', 'fa-solid fa-utensils'],
                    ['transporte-logistica', 'Transporte y logística', 'fa-solid fa-truck-fast'],
                    ['practicas', 'Prácticas profesionales', 'fa-solid fa-user-graduate'],
                    ['freelance', 'Freelance y proyectos', 'fa-solid fa-laptop-code'],
                ],
            ],
            'vehiculos' => [
                'Vehículos', 'fa-solid fa-car-side', ['PRODUCT'],
                'Autos, camionetas, motos y repuestos.',
                'Vehículos en venta en Chile | YoBusco',
                'Compra y vende autos, camionetas, motos, camiones y repuestos de forma simple y segura.',
                [
                    ['autos', 'Autos', 'fa-solid fa-car'],
                    ['camionetas', 'Camionetas y SUV', 'fa-solid fa-truck-pickup'],
                    ['motos', 'Motos', 'fa-solid fa-motorcycle'],
                    ['camiones', 'Camiones y buses', 'fa-solid fa-truck'],
                    ['bicicletas', 'Bicicletas', 'fa-solid fa-bicycle'],
                    ['repuestos', 'Repuestos y accesorios', 'fa-solid fa-gears'],
                    ['maquinaria', 'Maquinaria', 'fa-solid fa-tractor'],
                ],
            ],
            'negocios' => [
                'Negocios', 'fa-solid fa-store', ['BUSINESS'],
                'Da a conocer tu negocio o encuentra empresas en tu zona.',
                'Negocios y empresas en Chile | YoBusco',
                'Directorio de negocios y empresas. Publica el tuyo y llega a más clientes.',
                [
                    ['restaurantes', 'Restaurantes y cafés', 'fa-solid fa-mug-saucer'],
                    ['comercio', 'Comercio y tiendas', 'fa-solid fa-cart-shopping'],
                    ['belleza', 'Belleza y estética', 'fa-solid fa-scissors'],
                    ['automotriz', 'Automotriz', 'fa-solid fa-car-wrench'],
                    ['salud-negocios', 'Salud y bienestar', 'fa-solid fa-hospital'],
                    ['educacion-negocios', 'Educación y capacitación', 'fa-solid fa-school'],
                    ['otros-negocios', 'Otros negocios', 'fa-solid fa-ellipsis'],
                ],
            ],
            'otros' => [
                'Otros', 'fa-solid fa-shapes', ['OTHER', 'REQUEST'],
                'Todo lo demás que no encaja en las categorías anteriores.',
                'Otras publicaciones | YoBusco',
                'Publicaciones diversas en YoBusco.',
                [
                    ['varios', 'Varios', 'fa-solid fa-shapes'],
                ],
            ],
        ];

        $pos   = 0;
        $count = 0;
        foreach ($tree as $slug => [$name, $icon, $types, $desc, $seoTitle, $seoDesc, $subs]) {
            $pos += 10;
            $row  = $this->db->table('categories')->where('slug', $slug)->get()->getRowArray();

            if ($row === null) {
                $this->db->table('categories')->insert([
                    'slug' => $slug, 'name' => $name, 'description' => $desc, 'icon' => $icon,
                    'listing_types' => json_encode($types), 'position' => $pos, 'is_active' => 1,
                    'show_in_home' => $slug === 'otros' ? 0 : 1,
                    'seo_title' => $seoTitle, 'seo_description' => $seoDesc,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $categoryId = (int) $this->db->insertID();
            } else {
                $categoryId = (int) $row['id'];
            }

            $subPos = 0;
            foreach ($subs as $sub) {
                $subPos += 10;
                [$subSlug, $subName, $subIcon] = $sub;
                $subTypes                       = $sub[3] ?? null;

                $exists = $this->db->table('subcategories')->where(['category_id' => $categoryId, 'slug' => $subSlug])->countAllResults();
                if ($exists > 0) {
                    continue;
                }

                $this->db->table('subcategories')->insert([
                    'category_id' => $categoryId, 'slug' => $subSlug, 'name' => $subName, 'icon' => $subIcon,
                    'listing_types' => $subTypes ? json_encode($subTypes) : null,
                    'position' => $subPos, 'is_active' => 1,
                    'seo_title' => $subName . ' en Chile | YoBusco',
                    'seo_description' => 'Encuentra y publica ' . mb_strtolower($subName) . ' en YoBusco. Busca, compara y contacta.',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $count++;
            }
        }

        $this->report('CategorySeeder: ' . count($tree) . " categorías, {$count} subcategorías nuevas.");
    }
}
