<?php

declare(strict_types=1);

namespace App\Database\Seeds\Support;

/**
 * Datos de demostración: personas y publicaciones ficticias de Chile (nombres, teléfonos y RUT inventados).
 * Los RUT usan cuerpos arbitrarios con dígito verificador calculado: no corresponden a personas reales.
 */
final class DemoCatalog
{
    /**
     * key => [nombre, apellidos, rol, comuna, plan, RUT (cuerpo), biografía]
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: int, 6: string}>
     */
    public static function users(): array
    {
        return [
            'superadmin' => ['Administrador', 'General', 'SUPER_ADMIN', 'santiago', 'free', 11111111, 'Cuenta de administración de demostración.'],
            'admin'      => ['Daniela', 'Soto', 'ADMIN', 'providencia', 'free', 12222222, 'Equipo de administración.'],
            'moderador'  => ['Marcela', 'Ortiz', 'MODERATOR', 'nunoa', 'free', 13333333, 'Equipo de moderación de contenido.'],
            'pro_elec'   => ['Camila', 'Rojas', 'USER', 'providencia', 'pro', 12345678, 'Electricista certificada con 12 años de experiencia en instalaciones residenciales.'],
            'pro_foto'   => ['Matías', 'Fuentes', 'USER', 'nunoa', 'plus', 14444444, 'Fotógrafo de eventos y retratos. Entrega rápida y edición incluida.'],
            'pro_gas'    => ['Jorge', 'Maldonado', 'USER', 'maipu', 'free', 15555555, 'Maestro gasfíter, trabajo garantizado.'],
            'biz'        => ['Rodrigo', 'Valdés', 'USER', 'las-condes', 'empresa', 12555444, 'Constructora con más de 15 años de trayectoria en la Región Metropolitana.'],
            'realtor'    => ['Paula', 'Ibáñez', 'USER', 'vina-del-mar', 'empresa', 13666777, 'Corredora de propiedades en la Región de Valparaíso.'],
            'u_ana'      => ['Ana', 'Pizarro', 'USER', 'nunoa', 'free', 16111111, 'Me gusta el deporte y reciclar objetos en buen estado.'],
            'u_luis'     => ['Luis', 'Contreras', 'USER', 'santiago', 'free', 16222222, 'Hago fletes y mudanzas en Santiago y vendo cosas que ya no uso.'],
            'u_sofia'    => ['Sofía', 'Navarro', 'USER', 'concepcion', 'free', 16333333, 'Estudiante de arquitectura.'],
            'u_pedro'    => ['Pedro', 'Araya', 'USER', 'la-serena', 'free', 16444444, ''],
            'u_isa'      => ['Isabel', 'Vergara', 'USER', 'temuco', 'free', 16555555, 'Busco buenos servicios para mi casa nueva.'],
            'u_tomas'    => ['Tomás', 'Herrera', 'USER', 'providencia', 'plus', 16666666, 'Coleccionista y vendedor ocasional.'],
        ];
    }

    /**
     * Publicaciones de ejemplo. `images` = cantidad de fotos generadas; `status` por defecto "published".
     *
     * @return list<array<string, mixed>>
     */
    public static function listings(): array
    {
        return [
            // ------------------------------------------------------------------ Productos
            ['owner' => 'u_ana', 'type' => 'PRODUCT', 'cat' => 'productos', 'sub' => 'deportes', 'commune' => 'nunoa', 'title' => 'Bicicleta de montaña aro 29 poco uso', 'price' => 280000, 'images' => 4, 'days' => 3,
                'desc' => 'Bicicleta MTB aro 29, cuadro de aluminio, 21 velocidades y frenos de disco. Solo la usé algunos fines de semana, está en excelente estado. Incluye casco y bomba de aire. Se puede probar sin compromiso.',
                'tags' => ['bicicleta', 'mtb', 'deporte'], 'detail' => ['brand' => 'Trek', 'model' => 'Marlin 5', 'item_condition' => 'like_new', 'shipping' => 'pickup']],
            ['owner' => 'u_luis', 'type' => 'PRODUCT', 'cat' => 'productos', 'sub' => 'computacion', 'commune' => 'santiago', 'title' => 'Notebook 15" Core i5 16GB RAM SSD 512GB', 'price' => 380000, 'mode' => 'negotiable', 'images' => 3, 'days' => 6,
                'desc' => 'Notebook en muy buen estado, ideal para trabajo y estudio. Core i5 de 10ª generación, 16 GB de RAM, SSD de 512 GB, pantalla Full HD. Batería con 4 horas de duración. Incluye cargador original y funda.',
                'tags' => ['notebook', 'computador', 'trabajo'], 'detail' => ['brand' => 'Lenovo', 'model' => 'IdeaPad 3', 'item_condition' => 'used', 'shipping' => 'both']],
            ['owner' => 'u_tomas', 'type' => 'PRODUCT', 'cat' => 'productos', 'sub' => 'musica', 'commune' => 'providencia', 'title' => 'Guitarra eléctrica tipo Stratocaster con amplificador', 'price' => 210000, 'images' => 3, 'days' => 9,
                'desc' => 'Guitarra eléctrica con tres micrófonos single coil, palanca de trémolo y estuche rígido. Se vende con amplificador de 20 W y cable. Perfecta para comenzar o para ensayos.',
                'tags' => ['guitarra', 'musica', 'amplificador'], 'detail' => ['brand' => 'Squier', 'model' => 'Affinity', 'item_condition' => 'used', 'shipping' => 'pickup']],
            ['owner' => 'u_sofia', 'type' => 'PRODUCT', 'cat' => 'productos', 'sub' => 'hogar', 'commune' => 'concepcion', 'title' => 'Sofá de tres cuerpos color gris', 'price' => 150000, 'mode' => 'negotiable', 'images' => 3, 'days' => 12,
                'desc' => 'Sofá cómodo de tres cuerpos en tela gris, estructura de madera. Sin manchas ni roturas. Retiro en Concepción centro; si necesitas flete lo coordinamos.',
                'tags' => ['sofa', 'living', 'muebles'], 'detail' => ['item_condition' => 'used', 'shipping' => 'pickup']],
            ['owner' => 'u_pedro', 'type' => 'PRODUCT', 'cat' => 'productos', 'sub' => 'electrodomesticos', 'commune' => 'la-serena', 'title' => 'Refrigerador No Frost 300 litros', 'price' => 190000, 'images' => 2, 'days' => 15,
                'desc' => 'Refrigerador No Frost de 300 litros, funcionando perfecto. Eficiencia energética A, dispensador de agua, dos años de uso. Se entrega con factura de compra original.',
                'tags' => ['refrigerador', 'cocina'], 'detail' => ['brand' => 'Samsung', 'item_condition' => 'used', 'shipping' => 'pickup', 'warranty_text' => '3 meses de garantía conmigo']],
            ['owner' => 'u_tomas', 'type' => 'PRODUCT', 'cat' => 'productos', 'sub' => 'celulares', 'commune' => 'providencia', 'title' => 'Smartphone 128GB con caja y accesorios', 'price' => 230000, 'images' => 3, 'days' => 2,
                'desc' => 'Teléfono liberado para todas las compañías, 128 GB de almacenamiento, batería al 91%. Incluye caja, cargador y una funda. Sin rayones en pantalla.',
                'tags' => ['celular', 'smartphone'], 'detail' => ['brand' => 'Samsung', 'model' => 'Galaxy A54', 'item_condition' => 'like_new', 'shipping' => 'both']],
            ['owner' => 'u_isa', 'type' => 'PRODUCT', 'cat' => 'productos', 'sub' => 'bebes-ninos', 'commune' => 'temuco', 'title' => 'Coche de paseo con silla de auto incluida', 'price' => 95000, 'images' => 2, 'days' => 20,
                'desc' => 'Coche de paseo 3 en 1 (coche, silla de auto y moisés) en buen estado. Ruedas con suspensión, plegado fácil. Lo vendo porque mi hijo ya creció.',
                'tags' => ['coche', 'bebe'], 'detail' => ['item_condition' => 'used', 'shipping' => 'pickup']],
            ['owner' => 'u_isa', 'type' => 'PRODUCT', 'cat' => 'productos', 'sub' => 'herramientas', 'commune' => 'temuco', 'title' => 'Taladro percutor inalámbrico con dos baterías', 'price' => 65000, 'images' => 2, 'days' => 25,
                'desc' => 'Taladro percutor de 18 V con dos baterías, cargador rápido y maletín. Poco uso, funciona perfecto. Ideal para trabajos en el hogar.',
                'tags' => ['taladro', 'herramientas'], 'detail' => ['brand' => 'Bosch', 'item_condition' => 'used', 'shipping' => 'both']],

            // ------------------------------------------------------------------ Vehículos
            ['owner' => 'u_pedro', 'type' => 'PRODUCT', 'cat' => 'vehiculos', 'sub' => 'autos', 'commune' => 'la-serena', 'title' => 'Hatchback 2018 bencina 1.6 manual 62.000 km', 'price' => 6900000, 'mode' => 'negotiable', 'images' => 4, 'days' => 7,
                'desc' => 'Auto en excelente estado, único dueño, mantenciones al día en servicio oficial. Aire acondicionado, 4 airbags, frenos ABS y cámara de retroceso. Revisión técnica y permiso de circulación vigentes.',
                'tags' => ['auto', 'hatchback'], 'detail' => ['brand' => 'Hyundai', 'model' => 'Accent', 'item_condition' => 'used', 'shipping' => 'none'],
                'attrs' => ['year' => '2018', 'mileage_km' => '62000', 'fuel' => 'bencina', 'transmission' => 'manual', 'doors' => '5', 'owners' => '1']],
            ['owner' => 'u_tomas', 'type' => 'PRODUCT', 'cat' => 'vehiculos', 'sub' => 'motos', 'commune' => 'providencia', 'title' => 'Moto 150cc ideal para reparto y ciudad', 'price' => 890000, 'images' => 3, 'days' => 11,
                'desc' => 'Moto de 150 cc muy económica en bencina, con baúl trasero y documentos al día. Perfecta para trabajar en reparto o moverte por la ciudad.',
                'tags' => ['moto', 'reparto'], 'detail' => ['brand' => 'Honda', 'item_condition' => 'used', 'shipping' => 'none'],
                'attrs' => ['year' => '2020', 'mileage_km' => '18000', 'fuel' => 'bencina', 'transmission' => 'manual']],

            // ------------------------------------------------------------------ Servicios
            ['owner' => 'pro_elec', 'type' => 'SERVICE', 'cat' => 'servicios', 'sub' => 'electricidad', 'commune' => 'providencia', 'title' => 'Electricista certificada: instalaciones, tableros y reparaciones', 'price' => 25000, 'mode' => 'from', 'images' => 3, 'days' => 18,
                'desc' => 'Instalaciones eléctricas residenciales y comerciales, cambio de tableros, detección de fallas, certificación TE1 y puesta a tierra. Trabajo garantizado y presupuesto sin costo. Atención de urgencias en Santiago oriente.',
                'tags' => ['electricista', 'tablero', 'instalaciones'], 'detail' => ['modality' => 'onsite', 'price_unit' => 'por visita', 'availability_text' => 'Lunes a sábado de 8:00 a 19:00', 'experience_years' => 12, 'response_time' => 'En menos de 2 horas', 'coverage' => ['providencia', 'nunoa', 'las-condes', 'santiago'],
                    'includes' => "Diagnóstico y presupuesto sin costo\nMateriales certificados\nGarantía de 6 meses"]],
            ['owner' => 'pro_foto', 'type' => 'SERVICE', 'cat' => 'servicios', 'sub' => 'fotografia', 'commune' => 'nunoa', 'title' => 'Fotografía de matrimonios, eventos y retratos', 'price' => 280000, 'mode' => 'from', 'images' => 5, 'days' => 8,
                'desc' => 'Cobertura fotográfica profesional para matrimonios, cumpleaños, eventos corporativos y sesiones de retrato. Entrego galería privada online con 150 fotos editadas en 7 días. Equipo de respaldo incluido.',
                'tags' => ['fotografo', 'matrimonio', 'eventos'], 'detail' => ['modality' => 'onsite', 'price_unit' => 'por evento', 'availability_text' => 'Fines de semana con reserva previa', 'experience_years' => 8, 'response_time' => 'En el día', 'coverage' => ['nunoa', 'providencia', 'las-condes', 'vina-del-mar', 'valparaiso'],
                    'includes' => "Galería online privada\n150 fotos editadas\nSegundo fotógrafo opcional"]],
            ['owner' => 'pro_gas', 'type' => 'SERVICE', 'cat' => 'servicios', 'sub' => 'gasfiteria', 'commune' => 'maipu', 'title' => 'Gasfitería: filtraciones, destapes y cambio de grifería', 'price' => 20000, 'mode' => 'from', 'images' => 2, 'days' => 14,
                'desc' => 'Reparación de filtraciones, destape de cañerías, instalación de calefón, grifería y artefactos sanitarios. Llego con herramientas y repuestos básicos. Atención en Maipú, Cerrillos y Pudahuel.',
                'tags' => ['gasfiter', 'filtraciones', 'destape'], 'detail' => ['modality' => 'onsite', 'price_unit' => 'por visita', 'availability_text' => 'Todos los días', 'experience_years' => 15, 'response_time' => 'En menos de 3 horas', 'coverage' => ['maipu', 'santiago']]],
            ['owner' => 'u_sofia', 'type' => 'SERVICE', 'cat' => 'servicios', 'sub' => 'clases', 'commune' => 'concepcion', 'title' => 'Clases particulares de matemática y física para enseñanza media', 'price' => 12000, 'images' => 1, 'days' => 22,
                'desc' => 'Refuerzo para enseñanza media y preparación PAES con ejemplos prácticos y material propio. Clases presenciales en Concepción u online por videollamada. Primera clase de prueba.',
                'tags' => ['clases', 'matematica', 'paes'], 'detail' => ['modality' => 'both', 'price_unit' => 'por hora', 'availability_text' => 'Tardes de lunes a viernes', 'experience_years' => 3, 'coverage' => ['concepcion']]],
            ['owner' => 'u_luis', 'type' => 'SERVICE', 'cat' => 'servicios', 'sub' => 'transporte', 'commune' => 'santiago', 'title' => 'Mudanzas y fletes en camioneta con ayudante', 'price' => 35000, 'mode' => 'from', 'images' => 2, 'days' => 16,
                'desc' => 'Fletes y mudanzas pequeñas y medianas dentro de Santiago, con camioneta cerrada y ayudante. Protección de muebles con mantas y embalaje incluido. Cotización según distancia y volumen.',
                'tags' => ['flete', 'mudanza', 'transporte'], 'detail' => ['modality' => 'onsite', 'price_unit' => 'por viaje', 'availability_text' => 'Todos los días', 'coverage' => ['santiago', 'providencia', 'nunoa', 'maipu']]],
            ['owner' => 'pro_foto', 'type' => 'SERVICE', 'cat' => 'servicios', 'sub' => 'video', 'commune' => 'nunoa', 'title' => 'Videos corporativos y reels para redes sociales', 'price' => 180000, 'mode' => 'from', 'images' => 3, 'days' => 5,
                'desc' => 'Producción de videos cortos para marcas y emprendimientos: guion, grabación con equipo profesional, edición y entrega en formato vertical y horizontal. Música con licencia incluida.',
                'tags' => ['video', 'reels', 'marketing'], 'detail' => ['modality' => 'both', 'price_unit' => 'por proyecto', 'availability_text' => 'Agenda con 5 días de anticipación', 'experience_years' => 6, 'coverage' => ['nunoa', 'providencia', 'santiago']]],
            ['owner' => 'pro_elec', 'type' => 'SERVICE', 'cat' => 'servicios', 'sub' => 'tecnicos', 'commune' => 'providencia', 'title' => 'Instalación de cámaras de seguridad y citofonía', 'price' => 90000, 'mode' => 'from', 'images' => 2, 'days' => 10,
                'desc' => 'Instalación y configuración de cámaras de seguridad, DVR, citofonía y alarmas. Dejo todo funcionando desde tu celular. Garantía escrita y soporte posterior.',
                'tags' => ['camaras', 'seguridad', 'citofonia'], 'detail' => ['modality' => 'onsite', 'price_unit' => 'por proyecto', 'experience_years' => 10, 'coverage' => ['providencia', 'nunoa', 'las-condes']]],

            // ------------------------------------------------------------------ Solicitudes (REQUEST)
            ['owner' => 'u_isa', 'type' => 'REQUEST', 'cat' => 'servicios', 'sub' => 'electricidad', 'commune' => 'temuco', 'title' => 'Busco electricista para instalar tablero y enchufes en casa nueva', 'price' => null, 'days' => 4, 'key' => 'req_elec',
                'desc' => 'Estoy habilitando una casa nueva de 90 m² y necesito instalar el tablero eléctrico, 12 enchufes y la iluminación de dos dormitorios. Prefiero a alguien con certificación y garantía. Puedo mostrar los planos.',
                'tags' => ['electricista', 'casa nueva'], 'request' => ['target_kind' => 'service', 'budget_min' => 150000, 'budget_max' => 350000, 'needed_by' => '+12 days', 'urgency' => 'normal', 'requirements' => ['Certificación SEC', 'Garantía por escrito', 'Materiales incluidos']]],
            ['owner' => 'u_ana', 'type' => 'REQUEST', 'cat' => 'servicios', 'sub' => 'transporte', 'commune' => 'nunoa', 'title' => 'Necesito flete para mudanza de Ñuñoa a Providencia el fin de semana', 'price' => null, 'days' => 2, 'key' => 'req_flete',
                'desc' => 'Mudanza de un departamento de 2 dormitorios (sin ascensor, tercer piso). Cajas, un sofá, una cama de dos plazas, lavadora y refrigerador. Busco camioneta con ayudante para el sábado en la mañana.',
                'tags' => ['mudanza', 'flete'], 'request' => ['target_kind' => 'service', 'budget_min' => 40000, 'budget_max' => 90000, 'needed_by' => '+5 days', 'urgency' => 'high', 'requirements' => ['Con ayudante', 'Seguro de carga', 'Sábado en la mañana']]],
            ['owner' => 'u_tomas', 'type' => 'REQUEST', 'cat' => 'servicios', 'sub' => 'fotografia', 'commune' => 'providencia', 'title' => 'Busco fotógrafo para cumpleaños de 15 años en Providencia', 'price' => null, 'days' => 6, 'key' => 'req_foto',
                'desc' => 'Celebramos los 15 años de mi hija en un salón de eventos en Providencia, de 20:00 a 02:00. Necesito cobertura fotográfica y un álbum digital. Cotizar considerando 6 horas.',
                'tags' => ['fotografo', 'cumpleaños'], 'request' => ['target_kind' => 'service', 'budget_min' => 150000, 'budget_max' => 300000, 'needed_by' => '+30 days', 'urgency' => 'low', 'requirements' => ['6 horas de cobertura', 'Álbum digital']]],
            ['owner' => 'u_pedro', 'type' => 'REQUEST', 'cat' => 'productos', 'sub' => 'computacion', 'commune' => 'la-serena', 'title' => 'Busco notebook usado hasta $300.000 para estudiar', 'price' => null, 'days' => 9, 'key' => 'req_note',
                'desc' => 'Mi hijo entra a la universidad y necesitamos un notebook usado en buen estado, con al menos 8 GB de RAM y disco SSD. Puedo retirar en La Serena o Coquimbo.',
                'tags' => ['notebook', 'usado'], 'request' => ['target_kind' => 'product', 'budget_min' => 150000, 'budget_max' => 300000, 'needed_by' => '+20 days', 'urgency' => 'normal', 'requirements' => ['8 GB de RAM mínimo', 'Disco SSD']]],
            ['owner' => 'u_isa', 'type' => 'REQUEST', 'cat' => 'propiedades', 'sub' => 'departamentos', 'commune' => 'nunoa', 'title' => 'Busco departamento de 2 dormitorios en arriendo en Ñuñoa', 'price' => null, 'days' => 3, 'key' => 'req_depto',
                'desc' => 'Busco departamento de 2 dormitorios, 1 baño, cerca del metro, que acepte mascotas (un perro pequeño). Presupuesto hasta $550.000 con gastos comunes incluidos. Disponibilidad inmediata.',
                'tags' => ['arriendo', 'departamento', 'mascotas'], 'request' => ['target_kind' => 'property', 'property_operation' => 'rent', 'budget_min' => 400000, 'budget_max' => 550000, 'needed_by' => '+25 days', 'urgency' => 'high', 'requirements' => ['Cerca del metro', 'Acepta mascotas', '2 dormitorios']]],
            ['owner' => 'u_sofia', 'type' => 'REQUEST', 'cat' => 'servicios', 'sub' => 'clases', 'commune' => 'concepcion', 'title' => 'Necesito clases particulares de inglés para entrevista de trabajo', 'price' => null, 'days' => 11, 'key' => 'req_ingles',
                'desc' => 'Tengo una entrevista en inglés en 3 semanas y necesito practicar conversación. Busco clases 2 veces por semana, online o presenciales en Concepción.',
                'tags' => ['ingles', 'clases'], 'request' => ['target_kind' => 'service', 'budget_min' => 8000, 'budget_max' => 15000, 'needed_by' => '+18 days', 'urgency' => 'normal', 'requirements' => ['Conversación', 'Online o presencial']]],

            // ------------------------------------------------------------------ Empleos
            ['owner' => 'biz', 'type' => 'JOB', 'cat' => 'trabajos', 'sub' => 'construccion-oficios', 'commune' => 'las-condes', 'title' => 'Maestro albañil con experiencia en obra gruesa', 'price' => null, 'days' => 4, 'images' => 1,
                'desc' => 'Constructora Los Andes busca maestro albañil con al menos 3 años de experiencia en obra gruesa para proyecto habitacional. Contrato indefinido, jornada completa, herramientas incluidas.',
                'tags' => ['albanil', 'construccion'], 'attrs' => ['company' => 'Constructora Los Andes SpA', 'contract_type' => 'indefinido', 'workday' => 'completa', 'remote' => '0', 'salary_min' => '750000', 'salary_max' => '950000', 'experience' => '3_5', 'vacancies' => '3']],
            ['owner' => 'biz', 'type' => 'JOB', 'cat' => 'trabajos', 'sub' => 'administracion', 'commune' => 'las-condes', 'title' => 'Asistente administrativo(a) para oficina de proyectos', 'price' => null, 'days' => 13,
                'desc' => 'Buscamos asistente administrativo(a) para apoyar la gestión de proyectos: coordinación de proveedores, control documental y atención de clientes. Manejo de Excel y Office requerido.',
                'tags' => ['administrativo', 'oficina'], 'attrs' => ['company' => 'Constructora Los Andes SpA', 'contract_type' => 'indefinido', 'workday' => 'completa', 'remote' => '0', 'salary_min' => '650000', 'salary_max' => '800000', 'experience' => '1_2', 'education' => 'tecnico', 'vacancies' => '1']],
            ['owner' => 'pro_foto', 'type' => 'JOB', 'cat' => 'trabajos', 'sub' => 'freelance', 'commune' => 'nunoa', 'title' => 'Editor(a) de video freelance para proyectos de marca', 'price' => null, 'days' => 17,
                'desc' => 'Busco editor(a) de video freelance para proyectos de marcas y redes sociales. Trabajo remoto por proyecto, pago por video entregado. Se requiere portafolio y manejo de Premiere o DaVinci.',
                'tags' => ['edicion', 'video', 'freelance'], 'attrs' => ['company' => 'Estudio Fuentes', 'contract_type' => 'freelance', 'workday' => 'flexible', 'remote' => '1', 'salary_min' => '120000', 'salary_max' => '250000', 'experience' => '1_2']],

            // ------------------------------------------------------------------ Propiedades en venta
            ['owner' => 'realtor', 'type' => 'PROPERTY_SALE', 'cat' => 'propiedades', 'sub' => 'departamentos', 'commune' => 'vina-del-mar', 'title' => 'Departamento 3D 2B con vista al mar en Viña del Mar', 'price' => 6200, 'currency' => 'UF', 'images' => 5, 'days' => 5,
                'desc' => 'Luminoso departamento con vista despejada al mar, 3 dormitorios (principal en suite), 2 baños, cocina equipada y terraza. Edificio con conserjería, gimnasio y piscina. A pasos de comercio y transporte.',
                'tags' => ['vista al mar', 'departamento'], 'property' => ['built_area' => 98, 'bedrooms' => 3, 'bathrooms' => 2, 'parking_spots' => 1, 'storage_units' => 1, 'has_terrace' => 1, 'terrace_area' => 10, 'orientation' => 'NW', 'year_built' => 2016, 'floor_number' => 12, 'total_floors' => 18, 'common_expenses' => 135000, 'condition_state' => 'used'],
                'features' => ['ascensor', 'conserje', 'gimnasio', 'piscina_comun', 'cocina_equipada', 'vista_despejada', 'cerca_playa', 'bano_suite']],
            ['owner' => 'realtor', 'type' => 'PROPERTY_SALE', 'cat' => 'propiedades', 'sub' => 'casas', 'commune' => 'valparaiso', 'title' => 'Casa familiar con jardín en cerro Alegre', 'price' => 9800, 'currency' => 'UF', 'images' => 4, 'days' => 9,
                'desc' => 'Casa de 4 dormitorios en excelente ubicación patrimonial, con jardín, quincho y dos estacionamientos. Remodelada recientemente con termopanel y calefacción. Ideal para familia o proyecto turístico.',
                'tags' => ['casa', 'jardin', 'cerro'], 'property' => ['land_area' => 260, 'built_area' => 170, 'bedrooms' => 4, 'bathrooms' => 3, 'parking_spots' => 2, 'has_garden' => 1, 'year_built' => 1985, 'condition_state' => 'used'],
                'features' => ['quincho_privado', 'termopanel', 'calefaccion_central', 'cierre_perimetral', 'cerca_comercio', 'vista_despejada']],
            ['owner' => 'u_tomas', 'type' => 'PROPERTY_SALE', 'cat' => 'propiedades', 'sub' => 'departamentos', 'commune' => 'providencia', 'title' => 'Departamento 1D 1B cerca del metro Los Leones', 'price' => 3100, 'currency' => 'UF', 'images' => 3, 'days' => 7,
                'desc' => 'Departamento de 1 dormitorio y 1 baño, ideal para inversión o primera vivienda. Edificio moderno con lavandería, bicicletero y conserjería. A pasos del metro y de parques.',
                'tags' => ['inversion', 'metro'], 'property' => ['built_area' => 41, 'bedrooms' => 1, 'bathrooms' => 1, 'parking_spots' => 0, 'storage_units' => 1, 'year_built' => 2019, 'floor_number' => 8, 'total_floors' => 20, 'common_expenses' => 70000, 'condition_state' => 'used'],
                'features' => ['ascensor', 'conserje', 'lavanderia_comun', 'bicicletero', 'cerca_metro', 'cerca_parques']],
            ['owner' => 'realtor', 'type' => 'PROPERTY_SALE', 'cat' => 'propiedades', 'sub' => 'parcelas', 'commune' => 'temuco', 'title' => 'Parcela de 5.000 m² con agua y luz cerca de Temuco', 'price' => 1450, 'currency' => 'UF', 'images' => 3, 'days' => 21,
                'desc' => 'Parcela plana de 5.000 m² con acceso por camino pavimentado, derechos de agua y factibilidad eléctrica. Rodeada de áreas verdes, a 15 minutos del centro de Temuco.',
                'tags' => ['parcela', 'campo'], 'property' => ['land_area' => 5000, 'topography' => 'flat', 'road_access' => 'paved', 'has_water' => 1, 'has_electricity' => 1, 'utilities_feasibility' => 1, 'rol_sii' => '1234-56'],
                'features' => ['cercado', 'derechos_agua', 'camino_pavimentado', 'arboles_frutales']],

            // ------------------------------------------------------------------ Propiedades en arriendo
            ['owner' => 'realtor', 'type' => 'PROPERTY_RENT', 'cat' => 'propiedades', 'sub' => 'departamentos', 'commune' => 'nunoa', 'title' => 'Arriendo departamento 2D 1B amoblado cerca del metro', 'price' => 520000, 'currency' => 'CLP', 'images' => 4, 'days' => 2,
                'desc' => 'Departamento de 2 dormitorios y 1 baño completamente amoblado, a una cuadra del metro. Edificio con conserjería y lavandería. Se aceptan mascotas pequeñas. Contrato mínimo de 12 meses.',
                'tags' => ['amoblado', 'metro', 'mascotas'], 'property' => ['built_area' => 58, 'bedrooms' => 2, 'bathrooms' => 1, 'parking_spots' => 0, 'furnished' => 1, 'pets_allowed' => 'yes', 'common_expenses' => 85000, 'deposit_months' => 1, 'min_contract_months' => 12, 'floor_number' => 5, 'total_floors' => 12, 'year_built' => 2017],
                'features' => ['ascensor', 'conserje', 'lavanderia_comun', 'cerca_metro', 'cerca_comercio']],
            ['owner' => 'realtor', 'type' => 'PROPERTY_RENT', 'cat' => 'propiedades', 'sub' => 'casas', 'commune' => 'concepcion', 'title' => 'Casa en arriendo 3D 2B con patio en Concepción', 'price' => 680000, 'currency' => 'CLP', 'images' => 3, 'days' => 10,
                'desc' => 'Casa de 3 dormitorios y 2 baños con patio trasero, cocina equipada y estacionamiento para dos autos. Barrio tranquilo cerca de colegios y áreas verdes. Disponible desde el próximo mes.',
                'tags' => ['casa', 'patio'], 'property' => ['land_area' => 200, 'built_area' => 120, 'bedrooms' => 3, 'bathrooms' => 2, 'parking_spots' => 2, 'has_garden' => 1, 'pets_allowed' => 'negotiable', 'deposit_months' => 1, 'min_contract_months' => 12, 'year_built' => 2008],
                'features' => ['cocina_equipada', 'cierre_perimetral', 'cerca_colegios', 'cerca_parques']],
            ['owner' => 'u_ana', 'type' => 'PROPERTY_RENT', 'cat' => 'propiedades', 'sub' => 'piezas', 'commune' => 'nunoa', 'title' => 'Pieza amoblada con baño privado para estudiante o profesional', 'price' => 230000, 'currency' => 'CLP', 'images' => 2, 'days' => 14,
                'desc' => 'Pieza individual amoblada con baño privado en departamento compartido, internet incluido. Ambiente tranquilo, ideal para estudiante o profesional. Gastos básicos incluidos.',
                'tags' => ['pieza', 'estudiante'], 'property' => ['built_area' => 14, 'bedrooms' => 1, 'bathrooms' => 1, 'furnished' => 1, 'pets_allowed' => 'no', 'deposit_months' => 1],
                'features' => ['internet_fibra', 'cerca_metro']],
            ['owner' => 'biz', 'type' => 'PROPERTY_RENT', 'cat' => 'propiedades', 'sub' => 'oficinas', 'commune' => 'las-condes', 'title' => 'Oficina de 85 m² habilitada en Las Condes', 'price' => 22, 'currency' => 'UF', 'images' => 3, 'days' => 19,
                'desc' => 'Oficina habilitada de 85 m² con 4 privados, sala de reuniones y cocina. Edificio con control de acceso y estacionamientos de visita. A pasos del metro.',
                'tags' => ['oficina', 'las condes'], 'property' => ['built_area' => 85, 'bathrooms' => 2, 'parking_spots' => 2, 'common_expenses' => 180000, 'deposit_months' => 2, 'min_contract_months' => 24, 'floor_number' => 6, 'total_floors' => 14],
                'features' => ['ascensor', 'seguridad_24h', 'aire_acondicionado', 'cerca_metro']],

            // ------------------------------------------------------------------ Negocios y otros
            ['owner' => 'biz', 'type' => 'BUSINESS', 'cat' => 'negocios', 'sub' => 'comercio', 'commune' => 'las-condes', 'title' => 'Constructora Los Andes: obras, ampliaciones y remodelaciones', 'price' => null, 'images' => 3, 'days' => 25,
                'desc' => 'Más de 15 años construyendo casas, ampliaciones y remodelaciones en la Región Metropolitana. Equipo propio, cumplimiento de plazos y garantía en cada obra. Cotizamos sin costo.',
                'tags' => ['constructora', 'remodelacion'], 'attrs' => ['opening_hours' => 'Lun a Vie 9:00 a 18:00', 'website' => 'https://losandes.example', 'delivery' => '0', 'founded_year' => '2009', 'employees_range' => '21_mas']],
            ['owner' => 'u_luis', 'type' => 'BUSINESS', 'cat' => 'negocios', 'sub' => 'restaurantes', 'commune' => 'santiago', 'title' => 'Sándwiches y completos al paso en el centro de Santiago', 'price' => null, 'images' => 3, 'days' => 20,
                'desc' => 'Local de comida rápida con sándwiches de lomito, churrascos y completos italianos. Ingredientes frescos todos los días, despacho a oficinas cercanas y menú ejecutivo al mediodía.',
                'tags' => ['comida', 'completos'], 'attrs' => ['opening_hours' => 'Lun a Sáb 9:00 a 20:00', 'delivery' => '1', 'founded_year' => '2018', 'employees_range' => '2_5']],
            ['owner' => 'u_ana', 'type' => 'OTHER', 'cat' => 'otros', 'sub' => 'varios', 'commune' => 'nunoa', 'title' => 'Regalo colección de libros de cocina para quien le sirva', 'price' => 0, 'mode' => 'free', 'images' => 2, 'days' => 1,
                'desc' => 'Regalo una colección de 20 libros de cocina en buen estado. Retiro en Ñuñoa, coordinamos por mensaje. Prefiero que se los lleve una sola persona.',
                'tags' => ['regalo', 'libros']],

            // ------------------------------------------------------------------ Estados especiales (para probar paneles y moderación)
            ['owner' => 'u_pedro', 'type' => 'PRODUCT', 'cat' => 'productos', 'sub' => 'musica', 'commune' => 'la-serena', 'title' => 'Teclado sintetizador 61 teclas (borrador sin terminar)', 'price' => 120000, 'status' => 'draft', 'days' => 1,
                'desc' => 'Teclado con 61 teclas sensibles al tacto, sonidos y ritmos incorporados.', 'tags' => ['teclado'], 'detail' => ['item_condition' => 'used']],
            ['owner' => 'u_luis', 'type' => 'PRODUCT', 'cat' => 'productos', 'sub' => 'videojuegos', 'commune' => 'santiago', 'title' => 'Consola de videojuegos con dos controles y 5 juegos', 'price' => 210000, 'images' => 2, 'status' => 'sold', 'days' => 18,
                'desc' => 'Consola en perfecto estado, con dos controles originales y cinco juegos. Vendida: se deja de ejemplo en el historial.', 'tags' => ['consola'], 'detail' => ['item_condition' => 'used']],
            ['owner' => 'u_tomas', 'type' => 'PRODUCT', 'cat' => 'productos', 'sub' => 'electronica', 'commune' => 'providencia', 'title' => 'Parlante bluetooth portátil resistente al agua', 'price' => 45000, 'images' => 2, 'status' => 'paused', 'days' => 24,
                'desc' => 'Parlante portátil con 12 horas de batería, resistente al agua, con luces. Publicación pausada por el vendedor.', 'tags' => ['parlante'], 'detail' => ['item_condition' => 'like_new']],
            ['owner' => 'u_pedro', 'type' => 'PRODUCT', 'cat' => 'productos', 'sub' => 'ropa', 'commune' => 'la-serena', 'title' => 'Chaqueta de cuero (rechazada para demostrar apelaciones)', 'price' => 60000, 'images' => 1, 'status' => 'rejected', 'days' => 10, 'reason' => 'La descripción incluye datos de contacto externos, algo que no permitimos en las publicaciones. Edítala y vuelve a enviarla.',
                'desc' => 'Chaqueta de cuero genuino talla M, poco uso. Escríbeme por fuera de la plataforma para cerrar el trato.', 'tags' => ['chaqueta'], 'detail' => ['item_condition' => 'used']],
        ];
    }
}
