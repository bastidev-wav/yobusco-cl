<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PropertyFeatureModel;
use App\Models\PropertyModel;

/**
 * Módulo inmobiliario: catálogo de características, campos según tipo de propiedad,
 * normalización de datos y resúmenes para tarjetas. La privacidad de ubicación se resuelve
 * en ListingService::refreshDerived (coordenadas públicas aproximadas vs. exactas privadas).
 */
class PropertyService
{
    /** Tipos de propiedad que se tratan como "terreno" (campos de terreno, sin dormitorios). */
    private const LAND = ['parcelas', 'terrenos', 'sitios'];

    private const NO_ROOMS = ['estacionamientos', 'bodegas', 'propiedades-industriales', 'parcelas', 'terrenos', 'sitios'];

    /** key => [etiqueta, grupo] */
    public const FEATURES = [
        // Edificio / condominio
        'ascensor' => ['Ascensor', 'Edificio y condominio'], 'conserje' => ['Conserjería', 'Edificio y condominio'],
        'seguridad_24h' => ['Seguridad 24 horas', 'Edificio y condominio'], 'gimnasio' => ['Gimnasio', 'Edificio y condominio'],
        'sala_multiuso' => ['Sala multiuso', 'Edificio y condominio'], 'piscina_comun' => ['Piscina común', 'Edificio y condominio'],
        'quincho_comun' => ['Quincho común', 'Edificio y condominio'], 'areas_verdes' => ['Áreas verdes', 'Edificio y condominio'],
        'estacionamiento_visitas' => ['Estacionamiento de visitas', 'Edificio y condominio'], 'bicicletero' => ['Bicicletero', 'Edificio y condominio'],
        'lavanderia_comun' => ['Lavandería común', 'Edificio y condominio'], 'condominio_cerrado' => ['Condominio cerrado', 'Edificio y condominio'],
        // Interior
        'calefaccion_central' => ['Calefacción central', 'Interior'], 'aire_acondicionado' => ['Aire acondicionado', 'Interior'],
        'cocina_equipada' => ['Cocina equipada', 'Interior'], 'logia' => ['Logia', 'Interior'], 'walk_in_closet' => ['Walk-in closet', 'Interior'],
        'chimenea' => ['Chimenea o salamandra', 'Interior'], 'termopanel' => ['Termopanel', 'Interior'], 'bano_suite' => ['Baño en suite', 'Interior'],
        'despensa' => ['Despensa', 'Interior'], 'escritorio' => ['Escritorio o home office', 'Interior'],
        // Exterior
        'quincho_privado' => ['Quincho privado', 'Exterior'], 'riego_automatico' => ['Riego automático', 'Exterior'],
        'cierre_perimetral' => ['Cierre perimetral', 'Exterior'], 'techo_terraza' => ['Terraza techada', 'Exterior'],
        // Servicios y conectividad
        'internet_fibra' => ['Fibra óptica', 'Servicios'], 'gas_natural' => ['Gas natural', 'Servicios'],
        'agua_caliente_central' => ['Agua caliente central', 'Servicios'], 'paneles_solares' => ['Paneles solares', 'Servicios'],
        'porton_automatico' => ['Portón automático', 'Servicios'],
        // Entorno
        'cerca_metro' => ['Cerca de metro o transporte', 'Entorno'], 'cerca_colegios' => ['Cerca de colegios', 'Entorno'],
        'cerca_comercio' => ['Cerca de comercio', 'Entorno'], 'cerca_parques' => ['Cerca de parques', 'Entorno'],
        'vista_despejada' => ['Vista despejada', 'Entorno'], 'cerca_playa' => ['Cerca de la playa', 'Entorno'],
        // Terrenos
        'cercado' => ['Terreno cercado', 'Terreno'], 'arboles_frutales' => ['Árboles frutales', 'Terreno'],
        'pozo' => ['Pozo de agua', 'Terreno'], 'derechos_agua' => ['Derechos de agua', 'Terreno'], 'camino_pavimentado' => ['Camino pavimentado', 'Terreno'],
    ];

    public const ORIENTATIONS = ['N' => 'Norte', 'NE' => 'Nororiente', 'E' => 'Oriente', 'SE' => 'Suroriente', 'S' => 'Sur', 'SW' => 'Surponiente', 'W' => 'Poniente', 'NW' => 'Norponiente'];

    public const CONDITIONS = ['new' => 'Nueva', 'used' => 'Usada', 'under_construction' => 'En construcción', 'to_renovate' => 'Para remodelar'];

    public const TOPOGRAPHY = ['flat' => 'Plano', 'slight_slope' => 'Leve pendiente', 'slope' => 'Con pendiente', 'mixed' => 'Mixto'];

    public const ROAD_ACCESS = ['paved' => 'Camino pavimentado', 'gravel' => 'Camino de ripio', 'dirt' => 'Camino de tierra', 'none' => 'Sin acceso directo'];

    /** 'land' | 'parking' | 'storage' | 'building' según la subcategoría. */
    public function kind(?string $subcategorySlug): string
    {
        return match (true) {
            in_array($subcategorySlug, self::LAND, true) => 'land',
            $subcategorySlug === 'estacionamientos'      => 'parking',
            $subcategorySlug === 'bodegas'               => 'storage',
            default                                       => 'building',
        };
    }

    public function hasRooms(?string $subcategorySlug): bool
    {
        return ! in_array($subcategorySlug, self::NO_ROOMS, true);
    }

    /**
     * Características aplicables según el tipo de propiedad (para el formulario).
     *
     * @return array<string, list<string>> grupo => claves
     */
    public function featureGroups(?string $subcategorySlug): array
    {
        $kind   = $this->kind($subcategorySlug);
        $groups = [];

        foreach (self::FEATURES as $key => [$label, $group]) {
            if ($kind === 'land' && ! in_array($group, ['Terreno', 'Servicios', 'Entorno'], true)) {
                continue;
            }
            if ($kind !== 'land' && $group === 'Terreno') {
                continue;
            }
            if (in_array($kind, ['parking', 'storage'], true) && ! in_array($group, ['Edificio y condominio', 'Entorno'], true)) {
                continue;
            }
            $groups[$group][] = $key;
        }

        return $groups;
    }

    /**
     * Normaliza y valida los campos numéricos/enum de una propiedad.
     *
     * @param array<string, mixed> $input
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>} [datos, errores]
     */
    public function sanitize(array $input, ?string $subcategorySlug, string $operation): array
    {
        $errors = [];
        $data   = [];

        $int = function (string $key, string $label, int $min = 0, int $max = 99) use ($input, &$data, &$errors): void {
            if (! array_key_exists($key, $input) || $input[$key] === '' || $input[$key] === null) {
                $data[$key] = null;

                return;
            }
            if (! preg_match('/^\d+$/', (string) $input[$key])) {
                $errors[$key] = "{$label} debe ser un número entero.";

                return;
            }
            $value = (int) $input[$key];
            if ($value < $min || $value > $max) {
                $errors[$key] = "{$label} debe estar entre {$min} y {$max}.";

                return;
            }
            $data[$key] = $value;
        };

        $dec = function (string $key, string $label, float $max = 99_999_999) use ($input, &$data, &$errors): void {
            if (! array_key_exists($key, $input) || $input[$key] === '' || $input[$key] === null) {
                $data[$key] = null;

                return;
            }
            $raw = str_replace(['.', ','], ['', '.'], preg_replace('/\s+/', '', (string) $input[$key]) ?? '');
            if (! is_numeric($raw) || (float) $raw < 0 || (float) $raw > $max) {
                $errors[$key] = "{$label} no es válido.";

                return;
            }
            $data[$key] = round((float) $raw, 2);
        };

        $enum = function (string $key, array $allowed) use ($input, &$data): void {
            $value      = $input[$key] ?? null;
            $data[$key] = ($value !== null && $value !== '' && isset($allowed[$value])) ? $value : null;
        };

        $kind = $this->kind($subcategorySlug);

        $dec('built_area', 'La superficie construida', 100_000);
        $dec('land_area', 'La superficie de terreno', 100_000_000);

        if ($this->hasRooms($subcategorySlug)) {
            $int('bedrooms', 'Dormitorios', 0, 30);
            $int('bathrooms', 'Baños', 0, 30);
        }

        if ($kind !== 'land') {
            $int('parking_spots', 'Estacionamientos', 0, 50);
            $int('storage_units', 'Bodegas', 0, 20);
            $int('year_built', 'El año de construcción', 1800, (int) date('Y') + 5);
            $int('floor_number', 'El piso', 0, 120);
            $int('total_floors', 'El total de pisos', 1, 150);
            $dec('terrace_area', 'La superficie de terraza', 5000);
            $dec('common_expenses', 'Los gastos comunes', 50_000_000);
            $enum('orientation', self::ORIENTATIONS);
            $enum('condition_state', self::CONDITIONS);
        }

        $dec('property_tax', 'Las contribuciones', 50_000_000);

        if ($kind === 'land') {
            $enum('topography', self::TOPOGRAPHY);
            $enum('road_access', self::ROAD_ACCESS);
            $data['has_water']             = ! empty($input['has_water']) ? 1 : 0;
            $data['has_electricity']       = ! empty($input['has_electricity']) ? 1 : 0;
            $data['has_sewage']            = ! empty($input['has_sewage']) ? 1 : 0;
            $data['utilities_feasibility'] = ! empty($input['utilities_feasibility']) ? 1 : 0;
            $rol                           = trim((string) ($input['rol_sii'] ?? ''));
            $data['rol_sii']               = $rol !== '' && preg_match('/^[0-9\-]{3,30}$/', $rol) ? $rol : null;
            if ($rol !== '' && $data['rol_sii'] === null) {
                $errors['rol_sii'] = 'El rol de avalúo solo puede tener números y guion.';
            }
        } else {
            $data['has_terrace'] = ! empty($input['has_terrace']) || ! empty($data['terrace_area']) ? 1 : 0;
            $data['has_garden']  = ! empty($input['has_garden']) ? 1 : 0;
            $data['has_pool']    = ! empty($input['has_pool']) ? 1 : 0;
            $data['furnished']   = ! empty($input['furnished']) ? 1 : 0;
        }

        if ($operation === 'rent') {
            $dep = $input['deposit_months'] ?? null;
            $data['deposit_months'] = ($dep !== null && $dep !== '' && is_numeric(str_replace(',', '.', (string) $dep)))
                ? min(max((float) str_replace(',', '.', (string) $dep), 0), 12) : null;
            $int('min_contract_months', 'El plazo mínimo de contrato', 1, 120);

            $pets                 = $input['pets_allowed'] ?? null;
            $data['pets_allowed'] = in_array($pets, ['yes', 'no', 'negotiable'], true) ? $pets : null;
        }

        $available            = trim((string) ($input['available_from'] ?? ''));
        $data['available_from'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $available) ? $available : null;

        return [$data, $errors];
    }

    public function save(int $listingId, string $operation, array $data): void
    {
        $data['operation'] = $operation === 'rent' ? 'rent' : 'sale';
        model(PropertyModel::class)->upsert(['listing_id' => $listingId], $data);
    }

    /**
     * @param list<string> $keys
     */
    public function saveFeatures(int $listingId, array $keys): void
    {
        $keys  = array_values(array_unique(array_filter($keys, static fn ($k): bool => isset(self::FEATURES[$k]))));
        $model = model(PropertyFeatureModel::class);
        $model->where('listing_id', $listingId)->delete();

        foreach ($keys as $key) {
            $model->insert(['listing_id' => $listingId, 'feature_key' => $key, 'created_at' => now_db()]);
        }
    }

    /**
     * @return list<string>
     */
    public function features(int $listingId): array
    {
        return array_column(model(PropertyFeatureModel::class)->where('listing_id', $listingId)->orderBy('feature_key')->findAll(), 'feature_key');
    }

    /** @return array<string, mixed>|null */
    public function find(int $listingId): ?array
    {
        return model(PropertyModel::class)->find($listingId);
    }

    /**
     * Resumen corto: "3 dorm · 2 baños · 120 m²".
     *
     * @param array<string, mixed> $row fila de properties (o tarjeta con bedrooms/bathrooms/built_area/land_area)
     */
    public function summary(array $row, ?string $subcategorySlug = null): string
    {
        $parts = [];
        if (! empty($row['bedrooms'])) {
            $parts[] = $row['bedrooms'] . ' dorm.';
        }
        if (! empty($row['bathrooms'])) {
            $parts[] = $row['bathrooms'] . ' ' . ((int) $row['bathrooms'] === 1 ? 'baño' : 'baños');
        }
        if (! empty($row['built_area'])) {
            $parts[] = rtrim(rtrim(number_format((float) $row['built_area'], 1, ',', '.'), '0'), ',') . ' m²';
        } elseif (! empty($row['land_area'])) {
            $parts[] = rtrim(rtrim(number_format((float) $row['land_area'], 1, ',', '.'), '0'), ',') . ' m² terreno';
        }

        return implode(' · ', $parts);
    }
}
