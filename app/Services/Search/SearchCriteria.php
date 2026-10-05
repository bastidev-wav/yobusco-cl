<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Enums\ListingType;

/**
 * Criterios de búsqueda normalizados y validados (independientes del motor).
 */
final class SearchCriteria
{
    public const SORTS = ['relevance', 'recent', 'price_asc', 'price_desc', 'rating', 'distance', 'featured'];

    public string $query = '';

    /** @var list<string> valores de ListingType */
    public array $types = [];

    public ?int $categoryId = null;

    public ?int $subcategoryId = null;

    public ?int $regionId = null;

    public ?int $communeId = null;

    /** Precios SIEMPRE en CLP (las UF/USD se convierten al guardar la publicación). */
    public ?int $priceMin = null;

    public ?int $priceMax = null;

    /** sale | rent (propiedades) */
    public ?string $operation = null;

    public ?int $bedroomsMin = null;

    public ?int $bathroomsMin = null;

    public ?int $parkingMin = null;

    public ?int $areaMin = null;

    public ?int $areaMax = null;

    public ?float $lat = null;

    public ?float $lng = null;

    public ?int $radiusKm = null;

    public string $sort = 'relevance';

    public int $page = 1;

    public int $perPage = 24;

    /** @var array<string, string|array{min?: float, max?: float}> filtros por atributo (listing_attributes) */
    public array $attributes = [];

    public ?string $condition = null;

    public ?string $urgency = null;

    public ?string $targetKind = null;

    public ?int $userId = null;

    /** @var list<string> */
    public array $statuses = ['published'];

    public bool $featuredOnly = false;

    public bool $withImages = false;

    /** false = no contar el total (portada, destacados): una consulta menos. */
    public bool $withTotal = true;

    public ?int $excludeId = null;

    /**
     * Construye criterios desde parámetros crudos (querystring). Todo se sanea.
     *
     * @param array<string, mixed> $in
     */
    public static function fromArray(array $in, int $defaultPerPage = 24): self
    {
        $c = new self();

        $c->query = mb_substr(trim(strip_tags((string) ($in['q'] ?? ''))), 0, 150);
        $c->perPage = min(max((int) ($in['per_page'] ?? $defaultPerPage), 6), 48);
        $c->page = max((int) ($in['page'] ?? 1), 1);

        $types = $in['type'] ?? $in['types'] ?? [];
        foreach ((array) $types as $t) {
            $enum = ListingType::tryFromInsensitive((string) $t);
            if ($enum !== null) {
                $c->types[] = $enum->value;
            }
        }
        $c->types = array_values(array_unique($c->types));

        $c->categoryId    = self::intOrNull($in['categoria'] ?? $in['category_id'] ?? null);
        $c->subcategoryId = self::intOrNull($in['subcategoria'] ?? $in['subcategory_id'] ?? null);
        $c->regionId      = self::intOrNull($in['region'] ?? $in['region_id'] ?? null);
        $c->communeId     = self::intOrNull($in['comuna'] ?? $in['commune_id'] ?? null);
        $c->priceMin      = self::moneyOrNull($in['precio_min'] ?? $in['price_min'] ?? null);
        $c->priceMax      = self::moneyOrNull($in['precio_max'] ?? $in['price_max'] ?? null);

        $op = $in['operacion'] ?? $in['operation'] ?? null;
        $c->operation = in_array($op, ['sale', 'rent'], true) ? $op : null;

        $c->bedroomsMin  = self::intOrNull($in['dormitorios'] ?? $in['bedrooms'] ?? null, 0, 30);
        $c->bathroomsMin = self::intOrNull($in['banos'] ?? $in['bathrooms'] ?? null, 0, 30);
        $c->parkingMin   = self::intOrNull($in['estacionamientos'] ?? null, 0, 30);
        $c->areaMin      = self::intOrNull($in['superficie_min'] ?? null, 0, 100_000_000);
        $c->areaMax      = self::intOrNull($in['superficie_max'] ?? null, 0, 100_000_000);

        $lat = $in['lat'] ?? null;
        $lng = $in['lng'] ?? null;
        if (is_numeric($lat) && is_numeric($lng) && abs((float) $lat) <= 90 && abs((float) $lng) <= 180) {
            $c->lat      = (float) $lat;
            $c->lng      = (float) $lng;
            $c->radiusKm = self::intOrNull($in['radio'] ?? $in['radius'] ?? 25, 1, 500) ?? 25;
        }

        $sort     = (string) ($in['orden'] ?? $in['sort'] ?? 'relevance');
        $c->sort  = in_array($sort, self::SORTS, true) ? $sort : 'relevance';
        $c->featuredOnly = ! empty($in['destacados']);
        $c->withImages   = ! empty($in['con_fotos']);

        $cond = $in['estado'] ?? $in['condition'] ?? null;
        $c->condition = in_array($cond, ['new', 'like_new', 'used', 'refurbished', 'for_parts'], true) ? $cond : null;
        $urg = $in['urgencia'] ?? null;
        $c->urgency = in_array($urg, ['low', 'normal', 'high', 'urgent'], true) ? $urg : null;

        foreach ((array) ($in['attr'] ?? []) as $key => $value) {
            if (! is_string($key) || ! preg_match('/^[a-z_]{2,40}$/', $key)) {
                continue;
            }
            if (is_array($value)) {
                $range = [];
                if (isset($value['min']) && is_numeric($value['min'])) {
                    $range['min'] = (float) $value['min'];
                }
                if (isset($value['max']) && is_numeric($value['max'])) {
                    $range['max'] = (float) $value['max'];
                }
                if ($range !== []) {
                    $c->attributes[$key] = $range;
                }
            } elseif ($value !== '' && $value !== null) {
                $c->attributes[$key] = mb_substr((string) $value, 0, 60);
            }
        }

        if ($c->sort === 'distance' && $c->lat === null) {
            $c->sort = 'relevance';
        }

        return $c;
    }

    /**
     * Parámetros para reconstruir la URL (paginación, canonical, filtros activos).
     *
     * @return array<string, mixed>
     */
    public function toQueryParams(bool $withPage = false): array
    {
        $p = array_filter([
            'q' => $this->query, 'type' => $this->types ?: null, 'categoria' => $this->categoryId, 'subcategoria' => $this->subcategoryId,
            'region' => $this->regionId, 'comuna' => $this->communeId, 'precio_min' => $this->priceMin, 'precio_max' => $this->priceMax,
            'operacion' => $this->operation, 'dormitorios' => $this->bedroomsMin, 'banos' => $this->bathroomsMin,
            'estacionamientos' => $this->parkingMin, 'superficie_min' => $this->areaMin, 'superficie_max' => $this->areaMax,
            'lat' => $this->lat, 'lng' => $this->lng, 'radio' => $this->radiusKm,
            'orden' => $this->sort !== 'relevance' ? $this->sort : null, 'estado' => $this->condition, 'urgencia' => $this->urgency,
            'destacados' => $this->featuredOnly ? 1 : null, 'con_fotos' => $this->withImages ? 1 : null,
            'attr' => $this->attributes ?: null,
            'page' => $withPage && $this->page > 1 ? $this->page : null,
        ], static fn ($v): bool => $v !== null && $v !== '' && $v !== []);

        return $p;
    }

    public function hasTextQuery(): bool
    {
        return $this->query !== '';
    }

    /** ¿Hay algún filtro además del texto? */
    public function hasFilters(): bool
    {
        $params = $this->toQueryParams();
        unset($params['q'], $params['orden']);

        return $params !== [];
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    private static function intOrNull(mixed $value, int $min = 1, int $max = PHP_INT_MAX): ?int
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }
        $int = (int) $value;

        return ($int >= $min && $int <= $max) ? $int : null;
    }

    private static function moneyOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $raw = preg_replace('/[^\d]/', '', (string) $value);

        return $raw === '' ? null : min((int) $raw, 9_000_000_000_000);
    }
}
