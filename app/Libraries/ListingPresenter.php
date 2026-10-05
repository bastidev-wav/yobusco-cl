<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Entities\Listing;
use App\Services\ListingDetailService;
use App\Services\PropertyService;

/**
 * Prepara los datos de presentación de una publicación (hechos clave, atributos y características)
 * para que las vistas no contengan lógica de negocio.
 */
final class ListingPresenter
{
    /**
     * Hechos clave en formato [icono, etiqueta, valor].
     *
     * @param array<string, mixed> $details resultado de ListingDetailService::load()
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function facts(Listing $listing, array $details): array
    {
        $facts = [];
        $add   = static function (string $icon, string $label, mixed $value) use (&$facts): void {
            if ($value !== null && $value !== '' && $value !== []) {
                $facts[] = [$icon, $label, (string) $value];
            }
        };
        $yes = static fn ($v): ?string => $v ? 'Sí' : null;

        if ($details['property'] !== null) {
            $p = $details['property'];
            $add('right-left', 'Operación', $p['operation'] === 'rent' ? 'Arriendo' : 'Venta');
            $add('ruler-combined', 'Superficie construida', area_label($p['built_area'] ?? null));
            $add('vector-square', 'Superficie de terreno', area_label($p['land_area'] ?? null));
            $add('bed', 'Dormitorios', $p['bedrooms'] ?? null);
            $add('bath', 'Baños', $p['bathrooms'] ?? null);
            $add('car', 'Estacionamientos', $p['parking_spots'] ?? null);
            $add('box', 'Bodegas', $p['storage_units'] ?? null);
            $add('stairs', 'Piso', isset($p['floor_number']) ? $p['floor_number'] . (isset($p['total_floors']) ? ' de ' . $p['total_floors'] : '') : null);
            $add('calendar', 'Año de construcción', $p['year_built'] ?? null);
            $add('compass', 'Orientación', PropertyService::ORIENTATIONS[$p['orientation'] ?? ''] ?? null);
            $add('house-circle-check', 'Estado', PropertyService::CONDITIONS[$p['condition_state'] ?? ''] ?? null);
            $add('couch', 'Amoblado', $yes($p['furnished'] ?? 0));
            $add('paw', 'Mascotas', ['yes' => 'Permitidas', 'no' => 'No permitidas', 'negotiable' => 'A convenir'][$p['pets_allowed'] ?? ''] ?? null);
            $add('umbrella-beach', 'Terraza', ! empty($p['terrace_area']) ? area_label($p['terrace_area']) : $yes($p['has_terrace'] ?? 0));
            $add('seedling', 'Jardín', $yes($p['has_garden'] ?? 0));
            $add('water-ladder', 'Piscina', $yes($p['has_pool'] ?? 0));
            $add('receipt', 'Gastos comunes', ! empty($p['common_expenses']) ? money($p['common_expenses']) : null);
            $add('landmark', 'Contribuciones', ! empty($p['property_tax']) ? money($p['property_tax']) : null);
            $add('shield', 'Garantía', ! empty($p['deposit_months']) ? rtrim(rtrim(number_format((float) $p['deposit_months'], 1, ',', '.'), '0'), ',') . ' meses' : null);
            $add('file-contract', 'Contrato mínimo', ! empty($p['min_contract_months']) ? $p['min_contract_months'] . ' meses' : null);
            $add('calendar-check', 'Disponible desde', ! empty($p['available_from']) ? date_es($p['available_from']) : null);
            $add('mountain', 'Topografía', PropertyService::TOPOGRAPHY[$p['topography'] ?? ''] ?? null);
            $add('road', 'Acceso', PropertyService::ROAD_ACCESS[$p['road_access'] ?? ''] ?? null);
            $add('droplet', 'Agua', $yes($p['has_water'] ?? 0));
            $add('bolt', 'Electricidad', $yes($p['has_electricity'] ?? 0));
            $add('toilet', 'Alcantarillado', $yes($p['has_sewage'] ?? 0));
            $add('clipboard-check', 'Factibilidad de servicios', $yes($p['utilities_feasibility'] ?? 0));
        }

        if ($details['product'] !== null) {
            $pr = $details['product'];
            $add('tag', 'Estado', ListingDetailService::CONDITIONS[$pr['item_condition'] ?? ''] ?? null);
            $add('copyright', 'Marca', $pr['brand'] ?? null);
            $add('barcode', 'Modelo', $pr['model'] ?? null);
            $add('layer-group', 'Cantidad', ($pr['quantity'] ?? 1) > 1 ? $pr['quantity'] : null);
            $add('right-left', 'Tipo de oferta', ListingDetailService::DEAL_TYPES[$pr['deal_type'] ?? ''] ?? null);
            $add('arrows-rotate', 'Se recibe a cambio', $pr['trade_wanted'] ?? null);
            $add('truck', 'Entrega', ListingDetailService::SHIPPING[$pr['shipping'] ?? ''] ?? null);
            $add('shield-halved', 'Garantía', $pr['warranty_text'] ?? null);
        }

        if ($details['service'] !== null) {
            $s = $details['service'];
            $add('location-crosshairs', 'Modalidad', ListingDetailService::MODALITIES[$s['modality'] ?? ''] ?? null);
            $coverage = ListingDetailService::COVERAGE[$s['coverage_type'] ?? ''] ?? null;
            if (($s['coverage_type'] ?? '') === 'radius' && ! empty($s['coverage_radius_km'])) {
                $coverage = 'Radio de ' . $s['coverage_radius_km'] . ' km';
            }
            $add('map', 'Cobertura', $coverage);
            $add('award', 'Experiencia', ! empty($s['experience_years']) ? $s['experience_years'] . ' años' : null);
            $add('stopwatch', 'Tiempo de respuesta', $s['response_time'] ?? null);
            $avail = $s['availability'] ?? null;
            $days  = $avail ? implode(', ', array_map(static fn (string $d): string => mb_substr(ListingDetailService::WEEKDAYS[$d] ?? $d, 0, 3), $avail['days'] ?? [])) : '';
            $hours = $avail && ! empty($avail['from']) && ! empty($avail['to']) ? $avail['from'] . ' a ' . $avail['to'] : '';
            $add('calendar-week', 'Disponibilidad', trim($days . ($days && $hours ? ' · ' : '') . $hours) ?: ($s['availability_text'] ?? null));
        }

        if ($details['request'] !== null) {
            $r = $details['request'];
            $add('magnifying-glass', 'Busca', ListingDetailService::TARGET_KINDS[$r['target_kind'] ?? ''] ?? null);
            $add('right-left', 'Operación', ['buy' => 'Comprar', 'rent' => 'Arrendar'][$r['property_operation'] ?? ''] ?? null);
            $add('wallet', 'Presupuesto', price_label(['type' => 'REQUEST', 'budget_min' => $r['budget_min'], 'budget_max' => $r['budget_max'], 'budget_currency' => $r['budget_currency']]));
            $add('calendar-day', 'Fecha necesaria', ! empty($r['needed_by']) ? date_es($r['needed_by']) . (! empty($r['date_flexible']) ? ' (flexible)' : '') : null);
            $add('bolt', 'Urgencia', ListingDetailService::URGENCY[$r['urgency'] ?? ''] ?? null);
        }

        // Atributos extra (empleo, negocio, vehículo)
        $schema = AttributeSchema::for($listing->typeEnum(), $listing->raw('category_slug'));
        foreach ($schema as $field) {
            $value = $details['attributes'][$field['key']] ?? null;
            if ($value === null || $value === '' || ($field['type'] === 'bool' && $value !== '1')) {
                continue;
            }
            $display = match ($field['type']) {
                'bool'   => 'Sí',
                'select' => $field['options'][$value] ?? $value,
                'number' => number_es((float) $value) . (! empty($field['unit']) ? ' ' . $field['unit'] : ''),
                default  => $value,
            };
            $add('circle-info', $field['label'], $display);
        }

        return $facts;
    }

    /**
     * Etiquetas de características de una propiedad agrupadas.
     *
     * @param list<string> $keys
     *
     * @return array<string, list<string>>
     */
    public static function featureGroups(array $keys): array
    {
        $groups = [];
        foreach ($keys as $key) {
            if (isset(PropertyService::FEATURES[$key])) {
                [$label, $group] = PropertyService::FEATURES[$key];
                $groups[$group][] = $label;
            }
        }

        return $groups;
    }
}
