<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Listing;
use App\Enums\ListingType;
use App\Libraries\AttributeSchema;
use App\Models\ListingAttributeModel;
use App\Models\ProductModel;
use App\Models\RequestModel;
use App\Models\ServiceModel;

/**
 * Datos específicos por tipo de publicación: productos, servicios, solicitudes,
 * propiedades y atributos extra. Centraliza saneamiento y persistencia.
 */
class ListingDetailService
{
    public const CONDITIONS = ['new' => 'Nuevo', 'like_new' => 'Como nuevo', 'used' => 'Usado', 'refurbished' => 'Reacondicionado', 'for_parts' => 'Para repuestos'];

    public const DEAL_TYPES = ['sale' => 'Venta', 'trade' => 'Permuta', 'sale_or_trade' => 'Venta o permuta'];

    public const SHIPPING = ['none' => 'Sin envío', 'pickup' => 'Retiro en persona', 'delivery' => 'Envío', 'both' => 'Retiro o envío'];

    public const MODALITIES = ['onsite' => 'Presencial', 'remote' => 'Remoto', 'both' => 'Presencial y remoto'];

    public const COVERAGE = ['commune' => 'Mi comuna', 'region' => 'Toda mi región', 'country' => 'Todo Chile', 'radius' => 'Radio en kilómetros'];

    public const URGENCY = ['low' => 'Sin apuro', 'normal' => 'Normal', 'high' => 'Pronto', 'urgent' => 'Urgente'];

    public const TARGET_KINDS = ['service' => 'Un servicio o profesional', 'product' => 'Un producto', 'property' => 'Una propiedad', 'job' => 'Empleo / trabajador', 'other' => 'Otra cosa'];

    public const WEEKDAYS = ['mon' => 'Lunes', 'tue' => 'Martes', 'wed' => 'Miércoles', 'thu' => 'Jueves', 'fri' => 'Viernes', 'sat' => 'Sábado', 'sun' => 'Domingo'];

    // ------------------------------------------------------------------
    // Lectura
    // ------------------------------------------------------------------

    /**
     * @return array{product: ?array<string, mixed>, service: ?array<string, mixed>, request: ?array<string, mixed>, property: ?array<string, mixed>, features: list<string>, attributes: array<string, string|null>}
     */
    public function load(Listing $listing): array
    {
        $type = $listing->typeEnum();

        return [
            'product'    => $type === ListingType::PRODUCT ? model(ProductModel::class)->find($listing->id) : null,
            'service'    => $type === ListingType::SERVICE ? model(ServiceModel::class)->find($listing->id) : null,
            'request'    => $type === ListingType::REQUEST ? model(RequestModel::class)->find($listing->id) : null,
            'property'   => $type->isProperty() ? service('properties')->find($listing->id) : null,
            'features'   => $type->isProperty() ? service('properties')->features($listing->id) : [],
            'attributes' => $this->attributes($listing->id),
        ];
    }

    /** @return array<string, string|null> */
    public function attributes(int $listingId): array
    {
        $rows = model(ListingAttributeModel::class)->where('listing_id', $listingId)->findAll();

        return array_column($rows, 'attr_value', 'attr_key');
    }

    // ------------------------------------------------------------------
    // Escritura
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, string> errores por campo
     */
    public function saveProduct(int $listingId, array $input): array
    {
        $errors = [];
        $deal   = $input['deal_type'] ?? 'sale';
        $cond   = $input['item_condition'] ?? 'used';
        $ship   = $input['shipping'] ?? 'pickup';
        $qty    = (int) ($input['quantity'] ?? 1);

        if (! isset(self::DEAL_TYPES[$deal])) {
            $errors['deal_type'] = 'Selecciona si es venta, permuta o ambas.';
        }
        if (! isset(self::CONDITIONS[$cond])) {
            $errors['item_condition'] = 'Selecciona el estado del producto.';
        }
        if ($qty < 1 || $qty > 9999) {
            $errors['quantity'] = 'La cantidad debe estar entre 1 y 9999.';
        }
        if ($errors !== []) {
            return $errors;
        }

        model(ProductModel::class)->upsert(['listing_id' => $listingId], [
            'deal_type' => $deal, 'brand' => $this->clip($input['brand'] ?? '', 80), 'model' => $this->clip($input['model'] ?? '', 120),
            'item_condition' => $cond, 'quantity' => $qty, 'trade_wanted' => $deal === 'sale' ? null : $this->clip($input['trade_wanted'] ?? '', 255),
            'shipping' => isset(self::SHIPPING[$ship]) ? $ship : 'pickup', 'warranty_text' => $this->clip($input['warranty_text'] ?? '', 160),
        ]);

        return [];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, string>
     */
    public function saveService(int $listingId, array $input): array
    {
        $errors   = [];
        $modality = $input['modality'] ?? 'onsite';
        $coverage = $input['coverage_type'] ?? 'commune';

        if (! isset(self::MODALITIES[$modality])) {
            $errors['modality'] = 'Selecciona la modalidad del servicio.';
        }
        if (! isset(self::COVERAGE[$coverage])) {
            $errors['coverage_type'] = 'Selecciona tu cobertura.';
        }

        $radius = null;
        if ($coverage === 'radius') {
            $radius = (int) ($input['coverage_radius_km'] ?? 0);
            if ($radius < 1 || $radius > 2000) {
                $errors['coverage_radius_km'] = 'Indica un radio entre 1 y 2000 km.';
            }
        }

        $years = ($input['experience_years'] ?? '') === '' ? null : (int) $input['experience_years'];
        if ($years !== null && ($years < 0 || $years > 70)) {
            $errors['experience_years'] = 'Los años de experiencia deben estar entre 0 y 70.';
        }

        if ($errors !== []) {
            return $errors;
        }

        $communes = array_values(array_unique(array_map('intval', (array) ($input['coverage_communes'] ?? []))));
        $communes = array_values(array_filter($communes, static fn (int $id): bool => service('geo')->commune($id) !== null));

        $days = array_values(array_intersect(array_keys(self::WEEKDAYS), (array) ($input['availability_days'] ?? [])));
        $from = preg_match('/^\d{2}:\d{2}$/', (string) ($input['availability_from'] ?? '')) ? $input['availability_from'] : null;
        $to   = preg_match('/^\d{2}:\d{2}$/', (string) ($input['availability_to'] ?? '')) ? $input['availability_to'] : null;

        model(ServiceModel::class)->upsert(['listing_id' => $listingId], [
            'modality' => $modality, 'price_unit' => $this->clip($input['price_unit'] ?? '', 40),
            'availability_text' => $this->clip($input['availability_text'] ?? '', 255),
            'availability' => $days === [] && $from === null && $to === null ? null : ['days' => $days, 'from' => $from, 'to' => $to],
            'coverage_type' => $coverage, 'coverage_radius_km' => $radius, 'coverage_communes' => $communes === [] ? null : $communes,
            'experience_years' => $years, 'certifications' => $this->lines($input['certifications'] ?? '', 10, 120),
            'includes' => $this->clip($input['includes'] ?? '', 1000), 'response_time' => $this->clip($input['response_time'] ?? '', 60),
        ]);

        return [];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, string>
     */
    public function saveRequest(int $listingId, array $input): array
    {
        $errors = [];
        $kind   = $input['target_kind'] ?? 'service';
        $urg    = $input['urgency'] ?? 'normal';
        $cur    = $input['budget_currency'] ?? 'CLP';

        if (! isset(self::TARGET_KINDS[$kind])) {
            $errors['target_kind'] = 'Selecciona qué estás buscando.';
        }
        if (! isset(self::URGENCY[$urg])) {
            $errors['urgency'] = 'Selecciona la urgencia.';
        }
        if (! in_array($cur, ['CLP', 'UF', 'USD'], true)) {
            $errors['budget_currency'] = 'Moneda no válida.';
        }

        $min = $this->money($input['budget_min'] ?? null);
        $max = $this->money($input['budget_max'] ?? null);
        if ($min === false || $max === false) {
            $errors['budget_max'] = 'El presupuesto debe ser un número válido.';
        } elseif ($min !== null && $max !== null && $min > $max) {
            $errors['budget_max'] = 'El presupuesto máximo no puede ser menor que el mínimo.';
        }

        $needed = trim((string) ($input['needed_by'] ?? ''));
        if ($needed !== '' && (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $needed) || strtotime($needed) === false)) {
            $errors['needed_by'] = 'La fecha no es válida.';
        }

        if ($errors !== []) {
            return $errors;
        }

        $operation = $input['property_operation'] ?? null;

        model(RequestModel::class)->upsert(['listing_id' => $listingId], [
            'target_kind' => $kind, 'property_operation' => in_array($operation, ['buy', 'rent'], true) ? $operation : null,
            'budget_min' => $min === false ? null : $min, 'budget_max' => $max === false ? null : $max, 'budget_currency' => $cur,
            'needed_by' => $needed !== '' ? $needed : null, 'date_flexible' => ! empty($input['date_flexible']) ? 1 : 0,
            'urgency' => $urg, 'requirements' => $this->lines($input['requirements'] ?? '', 15, 160),
        ]);

        return [];
    }

    /**
     * Reemplaza los atributos extra de una publicación según el esquema.
     *
     * @param list<array<string, mixed>> $schema
     * @param array<string, mixed>       $input
     *
     * @return array<string, string> errores
     */
    public function saveAttributes(int $listingId, array $schema, array $input): array
    {
        [$clean, $errors] = AttributeSchema::sanitize($schema, $input);
        if ($errors !== []) {
            return $errors;
        }

        $model = model(ListingAttributeModel::class);
        $model->where('listing_id', $listingId)->delete();

        $types = array_column($schema, 'type', 'key');
        foreach ($clean as $key => $value) {
            if ($value === null || ($types[$key] === 'bool' && $value === '0')) {
                continue;
            }
            $model->insert([
                'listing_id' => $listingId, 'attr_key' => $key, 'attr_value' => $value,
                'value_num' => $types[$key] === 'number' ? (float) $value : null,
            ]);
        }

        return [];
    }

    // ------------------------------------------------------------------
    // Valores de formulario (permiten guardar pasos del asistente de forma parcial)
    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function productForm(?array $row): array
    {
        return [
            'deal_type' => $row['deal_type'] ?? 'sale', 'brand' => $row['brand'] ?? '', 'model' => $row['model'] ?? '',
            'item_condition' => $row['item_condition'] ?? 'used', 'quantity' => $row['quantity'] ?? 1,
            'trade_wanted' => $row['trade_wanted'] ?? '', 'shipping' => $row['shipping'] ?? 'pickup', 'warranty_text' => $row['warranty_text'] ?? '',
        ];
    }

    /** @return array<string, mixed> */
    public function serviceForm(?array $row): array
    {
        $avail = $row['availability'] ?? null;

        return [
            'modality' => $row['modality'] ?? 'onsite', 'price_unit' => $row['price_unit'] ?? '',
            'availability_text' => $row['availability_text'] ?? '', 'availability_days' => $avail['days'] ?? [],
            'availability_from' => $avail['from'] ?? '', 'availability_to' => $avail['to'] ?? '',
            'coverage_type' => $row['coverage_type'] ?? 'commune', 'coverage_radius_km' => $row['coverage_radius_km'] ?? '',
            'coverage_communes' => $row['coverage_communes'] ?? [], 'experience_years' => $row['experience_years'] ?? '',
            'certifications' => implode("\n", $row['certifications'] ?? []), 'includes' => $row['includes'] ?? '', 'response_time' => $row['response_time'] ?? '',
        ];
    }

    /** @return array<string, mixed> */
    public function requestForm(?array $row): array
    {
        return [
            'target_kind' => $row['target_kind'] ?? 'service', 'property_operation' => $row['property_operation'] ?? '',
            'budget_min' => isset($row['budget_min']) ? (string) (float) $row['budget_min'] : '',
            'budget_max' => isset($row['budget_max']) ? (string) (float) $row['budget_max'] : '',
            'budget_currency' => $row['budget_currency'] ?? 'CLP', 'needed_by' => $row['needed_by'] ?? '',
            'date_flexible' => $row['date_flexible'] ?? 1, 'urgency' => $row['urgency'] ?? 'normal',
            'requirements' => implode("\n", $row['requirements'] ?? []),
        ];
    }

    // ------------------------------------------------------------------

    private function clip(mixed $value, int $max): ?string
    {
        $value = mb_substr(trim(strip_tags((string) $value)), 0, $max);

        return $value === '' ? null : $value;
    }

    /**
     * @return list<string>|null
     */
    private function lines(mixed $value, int $maxItems, int $maxLength): ?array
    {
        $items = is_array($value) ? $value : preg_split('/\r\n|\r|\n/', (string) $value);
        $items = array_values(array_filter(array_map(fn ($line): string => mb_substr(trim(strip_tags((string) $line)), 0, $maxLength), $items ?: []), static fn (string $l): bool => $l !== ''));

        return $items === [] ? null : array_slice($items, 0, $maxItems);
    }

    /** @return float|null|false null = vacío, false = inválido */
    private function money(mixed $value): float|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        $raw = str_replace(['.', ',', '$', ' '], ['', '.', '', ''], (string) $value);

        return is_numeric($raw) && (float) $raw >= 0 && (float) $raw < 1_000_000_000_000 ? (float) $raw : false;
    }
}
