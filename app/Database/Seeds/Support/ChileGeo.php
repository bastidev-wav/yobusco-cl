<?php

declare(strict_types=1);

namespace App\Database\Seeds\Support;

/**
 * División político-administrativa de Chile: 16 regiones, 56 provincias y las 346 comunas,
 * con la latitud/longitud aproximada de la capital comunal (suficiente para mapas, distancias
 * y ubicación aproximada de publicaciones; no es cartografía oficial).
 *
 * Formato: código de región => [provincia => [[comuna, lat, lng], ...]]
 */
final class ChileGeo
{
    /** Comunas marcadas como "principales" (accesos rápidos y sugerencias). */
    public const MAJOR = [
        'Arica', 'Iquique', 'Antofagasta', 'Calama', 'Copiapó', 'La Serena', 'Coquimbo', 'Valparaíso', 'Viña del Mar', 'Santiago', 'Las Condes', 'Providencia',
        'Ñuñoa', 'Maipú', 'Rancagua', 'Talca', 'Curicó', 'Chillán', 'Concepción', 'Talcahuano', 'San Pedro de la Paz', 'Chiguayante', 'Los Ángeles', 'Temuco',
        'Valdivia', 'Puerto Montt', 'Osorno', 'Punta Arenas', 'Coyhaique',
    ];

    /**
     * @return array<string, array<string, list<array{0: string, 1: float, 2: float}>>>
     */
    public static function communes(): array
    {
        return [
            'XV' => [
                'Arica' => [['Arica', -18.4783, -70.3126], ['Camarones', -19.0117, -69.8736]],
                'Parinacota' => [['Putre', -18.1959, -69.5593], ['General Lagos', -17.5958, -69.4764]],
            ],
            'I' => [
                'Iquique' => [['Iquique', -20.2307, -70.1357], ['Alto Hospicio', -20.2708, -70.1000]],
                'Tamarugal' => [['Pozo Almonte', -20.2564, -69.7869], ['Camiña', -19.3119, -69.4264], ['Colchane', -19.2767, -68.6367], ['Huara', -19.9967, -69.7708], ['Pica', -20.4900, -69.3294]],
            ],
            'II' => [
                'Antofagasta' => [['Antofagasta', -23.6509, -70.3975], ['Mejillones', -23.1000, -70.4500], ['Sierra Gorda', -22.8975, -69.3178], ['Taltal', -25.4072, -70.4856]],
                'El Loa' => [['Calama', -22.4667, -68.9333], ['Ollagüe', -21.2250, -68.2547], ['San Pedro de Atacama', -22.9109, -68.2001]],
                'Tocopilla' => [['Tocopilla', -22.0920, -70.1979], ['María Elena', -22.3500, -69.6667]],
            ],
            'III' => [
                'Copiapó' => [['Copiapó', -27.3668, -70.3323], ['Caldera', -27.0667, -70.8167], ['Tierra Amarilla', -27.4833, -70.2667]],
                'Chañaral' => [['Chañaral', -26.3453, -70.6228], ['Diego de Almagro', -26.3667, -70.0500]],
                'Huasco' => [['Vallenar', -28.5750, -70.7586], ['Alto del Carmen', -28.7500, -70.4833], ['Freirina', -28.5000, -71.0833], ['Huasco', -28.4631, -71.2217]],
            ],
            'IV' => [
                'Elqui' => [['La Serena', -29.9027, -71.2519], ['Coquimbo', -29.9533, -71.3436], ['Andacollo', -30.2333, -71.0833], ['La Higuera', -29.5000, -71.2500], ['Paiguano', -30.0333, -70.5167], ['Vicuña', -30.0319, -70.7081]],
                'Choapa' => [['Illapel', -31.6310, -71.1653], ['Canela', -31.4000, -71.4500], ['Los Vilos', -31.9167, -71.5167], ['Salamanca', -31.7750, -70.9667]],
                'Limarí' => [['Ovalle', -30.6015, -71.2003], ['Combarbalá', -31.1833, -71.0000], ['Monte Patria', -30.6933, -70.9500], ['Punitaqui', -30.8333, -71.2667], ['Río Hurtado', -30.2500, -70.6667]],
            ],
            'V' => [
                'Valparaíso' => [['Valparaíso', -33.0472, -71.6127], ['Casablanca', -33.3167, -71.4167], ['Concón', -32.9283, -71.5183], ['Juan Fernández', -33.6333, -78.8333], ['Puchuncaví', -32.7167, -71.4167], ['Quintero', -32.7833, -71.5333], ['Viña del Mar', -33.0153, -71.5500]],
                'Isla de Pascua' => [['Isla de Pascua', -27.1127, -109.3497]],
                'Los Andes' => [['Los Andes', -32.8337, -70.5983], ['Calle Larga', -32.8500, -70.6333], ['Rinconada', -32.8333, -70.7000], ['San Esteban', -32.8000, -70.5833]],
                'Petorca' => [['La Ligua', -32.4500, -71.2333], ['Cabildo', -32.4167, -71.0667], ['Papudo', -32.5083, -71.4500], ['Petorca', -32.2500, -70.9333], ['Zapallar', -32.5500, -71.4667]],
                'Quillota' => [['Quillota', -32.8794, -71.2476], ['La Calera', -32.7847, -71.2128], ['Hijuelas', -32.8000, -71.1500], ['La Cruz', -32.8167, -71.2333], ['Nogales', -32.7500, -71.2167]],
                'San Antonio' => [['San Antonio', -33.5933, -71.6122], ['Algarrobo', -33.3667, -71.6667], ['Cartagena', -33.5500, -71.6000], ['El Quisco', -33.3961, -71.6958], ['El Tabo', -33.4500, -71.6667], ['Santo Domingo', -33.6333, -71.6333]],
                'San Felipe de Aconcagua' => [['San Felipe', -32.7500, -70.7167], ['Catemu', -32.6833, -70.9667], ['Llaillay', -32.8500, -70.9667], ['Panquehue', -32.8000, -70.8333], ['Putaendo', -32.6333, -70.7167], ['Santa María', -32.7500, -70.6667]],
                'Marga Marga' => [['Quilpué', -33.0475, -71.4425], ['Limache', -33.0000, -71.2667], ['Olmué', -33.0000, -71.1833], ['Villa Alemana', -33.0422, -71.3733]],
            ],
            'RM' => [
                'Santiago' => [
                    ['Cerrillos', -33.5000, -70.7200], ['Cerro Navia', -33.4200, -70.7400], ['Conchalí', -33.3850, -70.6750], ['El Bosque', -33.5650, -70.6750], ['Estación Central', -33.4570, -70.6830],
                    ['Huechuraba', -33.3650, -70.6400], ['Independencia', -33.4200, -70.6600], ['La Cisterna', -33.5300, -70.6600], ['La Florida', -33.5226, -70.5985], ['La Granja', -33.5400, -70.6250],
                    ['La Pintana', -33.5800, -70.6300], ['La Reina', -33.4450, -70.5350], ['Las Condes', -33.4081, -70.5675], ['Lo Barnechea', -33.3500, -70.5167], ['Lo Espejo', -33.5200, -70.6900],
                    ['Lo Prado', -33.4450, -70.7200], ['Macul', -33.4900, -70.5990], ['Maipú', -33.5100, -70.7575], ['Ñuñoa', -33.4569, -70.5975], ['Pedro Aguirre Cerda', -33.4850, -70.6700],
                    ['Peñalolén', -33.4870, -70.5340], ['Providencia', -33.4314, -70.6093], ['Pudahuel', -33.4400, -70.7600], ['Quilicura', -33.3600, -70.7300], ['Quinta Normal', -33.4300, -70.6900],
                    ['Recoleta', -33.4050, -70.6400], ['Renca', -33.4050, -70.7260], ['San Joaquín', -33.4950, -70.6250], ['San Miguel', -33.4980, -70.6500], ['San Ramón', -33.5350, -70.6400],
                    ['Santiago', -33.4489, -70.6693], ['Vitacura', -33.3833, -70.5667],
                ],
                'Cordillera' => [['Puente Alto', -33.6117, -70.5758], ['Pirque', -33.6700, -70.5800], ['San José de Maipo', -33.6400, -70.3500]],
                'Chacabuco' => [['Colina', -33.2000, -70.6700], ['Lampa', -33.2800, -70.8800], ['Tiltil', -33.0833, -70.9333]],
                'Maipo' => [['San Bernardo', -33.5922, -70.6996], ['Buin', -33.7333, -70.7500], ['Calera de Tango', -33.6300, -70.7700], ['Paine', -33.8100, -70.7400]],
                'Melipilla' => [['Melipilla', -33.6870, -71.2150], ['Alhué', -34.0333, -71.1000], ['Curacaví', -33.4000, -71.1333], ['María Pinto', -33.5167, -71.1167], ['San Pedro', -33.9000, -71.4667]],
                'Talagante' => [['Talagante', -33.6650, -70.9300], ['El Monte', -33.6833, -70.9833], ['Isla de Maipo', -33.7500, -70.9000], ['Padre Hurtado', -33.5700, -70.8100], ['Peñaflor', -33.6100, -70.8800]],
            ],
            'VI' => [
                'Cachapoal' => [
                    ['Rancagua', -34.1708, -70.7444], ['Codegua', -34.0333, -70.6667], ['Coinco', -34.2667, -71.0833], ['Coltauco', -34.2833, -71.0667], ['Doñihue', -34.2167, -70.9667],
                    ['Graneros', -34.0667, -70.7167], ['Las Cabras', -34.2917, -71.3167], ['Machalí', -34.1833, -70.6500], ['Malloa', -34.4500, -70.9500], ['Mostazal', -33.9833, -70.7000],
                    ['Olivar', -34.2167, -70.8333], ['Peumo', -34.3833, -71.1667], ['Pichidegua', -34.3667, -71.3000], ['Quinta de Tilcoco', -34.3500, -70.9333], ['Rengo', -34.4167, -70.8667],
                    ['Requínoa', -34.2833, -70.8167], ['San Vicente', -34.4333, -71.0833],
                ],
                'Cardenal Caro' => [['Pichilemu', -34.3872, -72.0042], ['La Estrella', -34.2000, -71.6667], ['Litueche', -34.1167, -71.7167], ['Marchihue', -34.4000, -71.6167], ['Navidad', -33.9333, -71.8333], ['Paredones', -34.6500, -71.9000]],
                'Colchagua' => [
                    ['San Fernando', -34.5833, -70.9889], ['Chépica', -34.7333, -71.2667], ['Chimbarongo', -34.7000, -71.0500], ['Lolol', -34.7333, -71.6500], ['Nancagua', -34.6667, -71.2000],
                    ['Palmilla', -34.6000, -71.3667], ['Peralillo', -34.4833, -71.4833], ['Placilla', -34.6333, -71.1167], ['Pumanque', -34.6000, -71.6333], ['Santa Cruz', -34.6400, -71.3600],
                ],
            ],
            'VII' => [
                'Talca' => [
                    ['Talca', -35.4264, -71.6554], ['Constitución', -35.3333, -72.4167], ['Curepto', -35.0833, -72.0167], ['Empedrado', -35.5983, -72.2750], ['Maule', -35.5167, -71.7000],
                    ['Pelarco', -35.3833, -71.4500], ['Pencahue', -35.3833, -71.8000], ['Río Claro', -35.2833, -71.2667], ['San Clemente', -35.5333, -71.4833], ['San Rafael', -35.2833, -71.5333],
                ],
                'Cauquenes' => [['Cauquenes', -35.9667, -72.3167], ['Chanco', -35.7333, -72.5333], ['Pelluhue', -35.8333, -72.5667]],
                'Curicó' => [
                    ['Curicó', -34.9857, -71.2394], ['Hualañé', -34.9667, -71.8167], ['Licantén', -34.9833, -72.0000], ['Molina', -35.1167, -71.2833], ['Rauco', -34.9167, -71.3167],
                    ['Romeral', -34.9667, -71.1333], ['Sagrada Familia', -35.0000, -71.3667], ['Teno', -34.8667, -71.1667], ['Vichuquén', -34.8833, -72.0000],
                ],
                'Linares' => [
                    ['Linares', -35.8467, -71.5933], ['Colbún', -35.7000, -71.4000], ['Longaví', -35.9667, -71.6833], ['Parral', -36.1500, -71.8333], ['Retiro', -36.0500, -71.7667],
                    ['San Javier', -35.6000, -71.7333], ['Villa Alegre', -35.6833, -71.6833], ['Yerbas Buenas', -35.7500, -71.5667],
                ],
            ],
            'XVI' => [
                'Diguillín' => [
                    ['Chillán', -36.6063, -72.1034], ['Bulnes', -36.7417, -72.3000], ['Chillán Viejo', -36.6270, -72.1360], ['El Carmen', -36.9000, -71.9667], ['Pemuco', -36.9667, -72.1000],
                    ['Pinto', -36.7000, -71.8995], ['Quillón', -36.7333, -72.4667], ['San Ignacio', -36.8167, -72.0333], ['Yungay', -37.1167, -72.0167],
                ],
                'Itata' => [['Quirihue', -36.2833, -72.5333], ['Cobquecura', -36.1333, -72.7833], ['Coelemu', -36.4833, -72.7000], ['Ninhue', -36.4000, -72.4000], ['Portezuelo', -36.5333, -72.4167], ['Ránquil', -36.6500, -72.5500], ['Treguaco', -36.4167, -72.6667]],
                'Punilla' => [['San Carlos', -36.4250, -71.9583], ['Coihueco', -36.6167, -71.8333], ['Ñiquén', -36.2833, -71.9000], ['San Fabián', -36.5500, -71.5500], ['San Nicolás', -36.5000, -72.2167]],
            ],
            'VIII' => [
                'Concepción' => [
                    ['Concepción', -36.8201, -73.0444], ['Coronel', -37.0167, -73.1500], ['Chiguayante', -36.9167, -73.0167], ['Florida', -36.8167, -72.6667], ['Hualqui', -36.9667, -72.9333],
                    ['Lota', -37.0833, -73.1500], ['Penco', -36.7406, -72.9958], ['San Pedro de la Paz', -36.8433, -73.1092], ['Santa Juana', -37.1667, -72.9333], ['Talcahuano', -36.7249, -73.1168],
                    ['Tomé', -36.6167, -72.9500], ['Hualpén', -36.7900, -73.0950],
                ],
                'Arauco' => [['Lebu', -37.6167, -73.6500], ['Arauco', -37.2500, -73.3167], ['Cañete', -37.8000, -73.4000], ['Contulmo', -38.0167, -73.2333], ['Curanilahue', -37.4667, -73.3500], ['Los Álamos', -37.6667, -73.4667], ['Tirúa', -38.3333, -73.5000]],
                'Biobío' => [
                    ['Los Ángeles', -37.4697, -72.3537], ['Antuco', -37.3333, -71.6833], ['Cabrero', -37.0333, -72.4000], ['Laja', -37.2833, -72.7167], ['Mulchén', -37.7167, -72.2333],
                    ['Nacimiento', -37.5000, -72.6667], ['Negrete', -37.5833, -72.5333], ['Quilaco', -37.6667, -71.9833], ['Quilleco', -37.4667, -71.9667], ['San Rosendo', -37.2667, -72.7333],
                    ['Santa Bárbara', -37.6667, -72.0167], ['Tucapel', -37.2833, -71.9500], ['Yumbel', -37.0833, -72.5667], ['Alto Biobío', -37.8000, -71.3167],
                ],
            ],
            'IX' => [
                'Cautín' => [
                    ['Temuco', -38.7359, -72.5904], ['Carahue', -38.7167, -73.1667], ['Cunco', -38.9333, -72.0333], ['Curarrehue', -39.3500, -71.5833], ['Freire', -38.9500, -72.6167],
                    ['Galvarino', -38.4000, -72.7833], ['Gorbea', -39.1000, -72.6667], ['Lautaro', -38.5333, -72.4333], ['Loncoche', -39.3667, -72.6333], ['Melipeuco', -38.8500, -71.7000],
                    ['Nueva Imperial', -38.7500, -72.9500], ['Padre Las Casas', -38.7667, -72.6000], ['Perquenco', -38.4167, -72.3667], ['Pitrufquén', -38.9833, -72.6333], ['Pucón', -39.2711, -71.9769],
                    ['Saavedra', -38.7833, -73.4000], ['Teodoro Schmidt', -39.0000, -73.1000], ['Toltén', -39.2167, -73.2333], ['Vilcún', -38.6667, -72.2333], ['Villarrica', -39.2857, -72.2279],
                    ['Cholchol', -38.6000, -72.8500],
                ],
                'Malleco' => [
                    ['Angol', -37.7956, -72.7167], ['Collipulli', -37.9500, -72.4333], ['Curacautín', -38.4333, -71.8833], ['Ercilla', -38.0500, -72.3833], ['Lonquimay', -38.4333, -71.2333],
                    ['Los Sauces', -37.9833, -72.8333], ['Lumaco', -38.1667, -72.9167], ['Purén', -38.0333, -73.0667], ['Renaico', -37.6667, -72.5833], ['Traiguén', -38.2500, -72.6667], ['Victoria', -38.2333, -72.3333],
                ],
            ],
            'XIV' => [
                'Valdivia' => [['Valdivia', -39.8142, -73.2459], ['Corral', -39.8833, -73.4333], ['Lanco', -39.4500, -72.7667], ['Los Lagos', -39.8500, -72.8167], ['Máfil', -39.6667, -72.9500], ['Mariquina', -39.5333, -72.9667], ['Paillaco', -40.0667, -72.8667], ['Panguipulli', -39.6333, -72.3333]],
                'Ranco' => [['La Unión', -40.2833, -73.0833], ['Futrono', -40.1333, -72.4000], ['Lago Ranco', -40.3167, -72.5000], ['Río Bueno', -40.3333, -72.9500]],
            ],
            'X' => [
                'Llanquihue' => [
                    ['Puerto Montt', -41.4693, -72.9424], ['Calbuco', -41.7667, -73.1333], ['Cochamó', -41.4833, -72.3000], ['Fresia', -41.1500, -73.4167], ['Frutillar', -41.1264, -73.0583],
                    ['Los Muermos', -41.4000, -73.4667], ['Llanquihue', -41.2583, -73.0053], ['Maullín', -41.6167, -73.6000], ['Puerto Varas', -41.3189, -72.9853],
                ],
                'Chiloé' => [
                    ['Castro', -42.4719, -73.7646], ['Ancud', -41.8697, -73.8283], ['Chonchi', -42.6167, -73.7833], ['Curaco de Vélez', -42.4333, -73.5833], ['Dalcahue', -42.3783, -73.6500],
                    ['Puqueldón', -42.6000, -73.6667], ['Queilén', -42.8833, -73.4833], ['Quellón', -43.1167, -73.6167], ['Quemchi', -42.1500, -73.4833], ['Quinchao', -42.4667, -73.4833],
                ],
                'Osorno' => [['Osorno', -40.5739, -73.1317], ['Puerto Octay', -40.9667, -72.9000], ['Purranque', -40.9167, -73.1667], ['Puyehue', -40.7167, -72.6000], ['Río Negro', -40.7833, -73.2167], ['San Juan de la Costa', -40.5167, -73.4000], ['San Pablo', -40.4000, -73.0167]],
                'Palena' => [['Chaitén', -42.9167, -72.7167], ['Futaleufú', -43.1833, -71.8667], ['Hualaihué', -41.9667, -72.4333], ['Palena', -43.6167, -71.8167]],
            ],
            'XI' => [
                'Coyhaique' => [['Coyhaique', -45.5712, -72.0685], ['Lago Verde', -44.2333, -71.8500]],
                'Aysén' => [['Aysén', -45.4000, -72.7000], ['Cisnes', -44.7333, -72.6833], ['Guaitecas', -43.8833, -73.7500]],
                'Capitán Prat' => [['Cochrane', -47.2500, -72.5667], ["O'Higgins", -48.4667, -72.5667], ['Tortel', -47.8000, -73.5333]],
                'General Carrera' => [['Chile Chico', -46.5333, -71.7333], ['Río Ibáñez', -46.3000, -71.9333]],
            ],
            'XII' => [
                'Magallanes' => [['Punta Arenas', -53.1638, -70.9171], ['Laguna Blanca', -52.3167, -71.2333], ['Río Verde', -52.6500, -71.4833], ['San Gregorio', -52.5833, -70.0667]],
                'Antártica Chilena' => [['Cabo de Hornos', -54.9333, -67.6167], ['Antártica', -62.2000, -58.9700]],
                'Tierra del Fuego' => [['Porvenir', -53.2933, -70.3667], ['Primavera', -52.7500, -69.2833], ['Timaukel', -53.9500, -69.1500]],
                'Última Esperanza' => [['Natales', -51.7236, -72.4875], ['Torres del Paine', -51.2667, -72.3500]],
            ],
        ];
    }
}
