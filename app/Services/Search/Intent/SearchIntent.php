<?php

declare(strict_types=1);

namespace App\Services\Search\Intent;

/**
 * Interpretación estructurada de una búsqueda en lenguaje natural.
 * Es la misma estructura que devolvería un parser basado en IA, por lo que ambos son
 * intercambiables (ver IntentParserInterface).
 */
final class SearchIntent
{
    /** @var 'find'|'offer' find = busca algo; offer = parece querer publicar/ofrecer */
    public string $intent = 'find';

    public ?string $categorySlug = null;

    public ?string $subcategorySlug = null;

    /** @var list<string> */
    public array $types = [];

    public ?int $communeId = null;

    public ?string $communeName = null;

    public ?int $priceMin = null;

    public ?int $priceMax = null;

    public ?int $bedrooms = null;

    public ?int $bathrooms = null;

    /** sale | rent */
    public ?string $operation = null;

    /** @var array<string, string> */
    public array $attributes = [];

    /** Texto que queda tras extraer filtros (se usa para la búsqueda textual). */
    public string $residual = '';

    public float $confidence = 0.0;

    /** @var list<array{key: string, label: string}> filtros detectados, mostrables como "chips" */
    public array $matches = [];

    public function __construct(public readonly string $raw = '')
    {
    }

    public function hasStructure(): bool
    {
        return $this->matches !== [];
    }

    /**
     * Parámetros compatibles con SearchCriteria::fromArray().
     *
     * @return array<string, mixed>
     */
    public function toCriteriaParams(): array
    {
        return array_filter([
            'q'           => $this->residual,
            'type'        => $this->types ?: null,
            'comuna'      => $this->communeId,
            'precio_min'  => $this->priceMin,
            'precio_max'  => $this->priceMax,
            'dormitorios' => $this->bedrooms,
            'banos'       => $this->bathrooms,
            'operacion'   => $this->operation,
        ], static fn ($v): bool => $v !== null && $v !== '' && $v !== []);
    }

    /**
     * Reconstruye una intención desde un arreglo (p. ej. la respuesta JSON de un modelo de IA).
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(string $raw, array $data): self
    {
        $i = new self($raw);
        foreach (['intent', 'categorySlug', 'subcategorySlug', 'communeId', 'communeName', 'priceMin', 'priceMax', 'bedrooms', 'bathrooms', 'operation', 'residual', 'confidence'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null) {
                $i->{$key} = $data[$key];
            }
        }
        $i->types      = array_values(array_filter((array) ($data['types'] ?? []), 'is_string'));
        $i->attributes = (array) ($data['attributes'] ?? []);
        $i->matches    = (array) ($data['matches'] ?? []);

        return $i;
    }
}
