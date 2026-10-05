<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Enums\ListingType;

/**
 * Esquema de atributos extra (tabla `listing_attributes`) por tipo y categoría.
 * Alimenta el formulario del asistente, la validación y la vista de detalle.
 *
 * Tipos de campo: text | number | select | bool.
 */
final class AttributeSchema
{
    /**
     * @return list<array{key: string, label: string, type: string, options?: array<string, string>, unit?: string, filter?: bool, help?: string, min?: int, max?: int}>
     */
    public static function for(ListingType $type, ?string $categorySlug = null): array
    {
        if ($type === ListingType::JOB) {
            return self::job();
        }

        if ($type === ListingType::BUSINESS) {
            return self::business();
        }

        if ($type === ListingType::PRODUCT && $categorySlug === 'vehiculos') {
            return self::vehicle();
        }

        return [];
    }

    /** @return array<string, string> clave => etiqueta de todos los atributos conocidos (para mostrar) */
    public static function labels(): array
    {
        $labels = [];
        foreach ([self::job(), self::business(), self::vehicle()] as $schema) {
            foreach ($schema as $field) {
                $labels[$field['key']] = $field['label'];
            }
        }

        return $labels;
    }

    /**
     * Valida y normaliza valores contra un esquema. Devuelve [valores limpios, errores].
     *
     * @param list<array<string, mixed>> $schema
     * @param array<string, mixed>       $input
     *
     * @return array{0: array<string, string|null>, 1: array<string, string>}
     */
    public static function sanitize(array $schema, array $input): array
    {
        $clean  = [];
        $errors = [];

        foreach ($schema as $field) {
            $key   = $field['key'];
            $value = $input[$key] ?? null;

            if ($field['type'] === 'bool') {
                $clean[$key] = ! empty($value) ? '1' : '0';

                continue;
            }

            $value = is_string($value) ? trim($value) : $value;
            if ($value === null || $value === '') {
                $clean[$key] = null;

                continue;
            }

            if ($field['type'] === 'number') {
                $number = str_replace(['.', ','], ['', '.'], (string) $value);
                if (! is_numeric($number)) {
                    $errors[$key] = $field['label'] . ' debe ser un número.';

                    continue;
                }
                $number = (float) $number;
                if (isset($field['min']) && $number < $field['min']) {
                    $errors[$key] = $field['label'] . ' no puede ser menor a ' . $field['min'] . '.';

                    continue;
                }
                if (isset($field['max']) && $number > $field['max']) {
                    $errors[$key] = $field['label'] . ' no puede ser mayor a ' . $field['max'] . '.';

                    continue;
                }
                $clean[$key] = (string) $number;
            } elseif ($field['type'] === 'select') {
                if (! isset(($field['options'] ?? [])[$value])) {
                    $errors[$key] = 'Selecciona una opción válida para ' . mb_strtolower($field['label']) . '.';

                    continue;
                }
                $clean[$key] = (string) $value;
            } else {
                $clean[$key] = mb_substr(trim(strip_tags((string) $value)), 0, 200);
            }
        }

        return [$clean, $errors];
    }

    private static function job(): array
    {
        return [
            ['key' => 'company', 'label' => 'Empresa o empleador', 'type' => 'text'],
            ['key' => 'contract_type', 'label' => 'Tipo de contrato', 'type' => 'select', 'filter' => true, 'options' => [
                'indefinido' => 'Indefinido', 'plazo_fijo' => 'Plazo fijo', 'honorarios' => 'Honorarios', 'part_time' => 'Part-time',
                'practica' => 'Práctica', 'freelance' => 'Freelance / por proyecto',
            ]],
            ['key' => 'workday', 'label' => 'Jornada', 'type' => 'select', 'options' => ['completa' => 'Completa', 'parcial' => 'Parcial', 'turnos' => 'Turnos', 'flexible' => 'Flexible']],
            ['key' => 'remote', 'label' => 'Trabajo remoto posible', 'type' => 'bool', 'filter' => true],
            ['key' => 'salary_min', 'label' => 'Sueldo mínimo (CLP)', 'type' => 'number', 'min' => 0],
            ['key' => 'salary_max', 'label' => 'Sueldo máximo (CLP)', 'type' => 'number', 'min' => 0],
            ['key' => 'experience', 'label' => 'Experiencia requerida', 'type' => 'select', 'options' => ['sin' => 'Sin experiencia', '1_2' => '1 a 2 años', '3_5' => '3 a 5 años', '5_mas' => 'Más de 5 años']],
            ['key' => 'education', 'label' => 'Nivel de estudios', 'type' => 'select', 'options' => ['media' => 'Media', 'tecnico' => 'Técnico', 'universitario' => 'Universitario', 'postgrado' => 'Postgrado']],
            ['key' => 'vacancies', 'label' => 'Vacantes', 'type' => 'number', 'min' => 1, 'max' => 500],
        ];
    }

    private static function business(): array
    {
        return [
            ['key' => 'opening_hours', 'label' => 'Horario de atención', 'type' => 'text', 'help' => 'Ej: Lun a Vie 9:00 a 18:00'],
            ['key' => 'website', 'label' => 'Sitio web', 'type' => 'text'],
            ['key' => 'instagram', 'label' => 'Instagram', 'type' => 'text'],
            ['key' => 'delivery', 'label' => 'Hace despachos', 'type' => 'bool', 'filter' => true],
            ['key' => 'founded_year', 'label' => 'Año de fundación', 'type' => 'number', 'min' => 1900, 'max' => 2100],
            ['key' => 'employees_range', 'label' => 'Tamaño del equipo', 'type' => 'select', 'options' => ['1' => 'Solo yo', '2_5' => '2 a 5 personas', '6_20' => '6 a 20 personas', '21_mas' => 'Más de 20']],
        ];
    }

    private static function vehicle(): array
    {
        return [
            ['key' => 'year', 'label' => 'Año', 'type' => 'number', 'filter' => true, 'min' => 1950, 'max' => 2100],
            ['key' => 'mileage_km', 'label' => 'Kilometraje', 'type' => 'number', 'filter' => true, 'unit' => 'km', 'min' => 0],
            ['key' => 'fuel', 'label' => 'Combustible', 'type' => 'select', 'filter' => true, 'options' => ['bencina' => 'Bencina', 'diesel' => 'Diésel', 'hibrido' => 'Híbrido', 'electrico' => 'Eléctrico', 'gas' => 'Gas']],
            ['key' => 'transmission', 'label' => 'Transmisión', 'type' => 'select', 'filter' => true, 'options' => ['manual' => 'Manual', 'automatica' => 'Automática']],
            ['key' => 'doors', 'label' => 'Puertas', 'type' => 'number', 'min' => 1, 'max' => 8],
            ['key' => 'owners', 'label' => 'Dueños anteriores', 'type' => 'number', 'min' => 0, 'max' => 20],
        ];
    }
}
