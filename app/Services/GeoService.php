<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\Text;
use Throwable;

/**
 * Regiones y comunas de Chile: listados, búsqueda, detección en texto libre.
 */
class GeoService
{
    /** @var array<int, array<string, mixed>>|null */
    private ?array $communes = null;

    /** @var array<int, array<string, mixed>>|null */
    private ?array $regions = null;

    /** @var array<string, int>|null nombre normalizado => id */
    private ?array $index = null;

    /** @return array<int, array<string, mixed>> id => región */
    public function regions(): array
    {
        if ($this->regions === null) {
            $rows          = db_connect()->table('regions')->orderBy('position', 'ASC')->get()->getResultArray();
            $this->regions = array_column($rows, null, 'id');
        }

        return $this->regions;
    }

    /**
     * Todas las comunas indexadas por id, con `region_name`.
     *
     * @return array<int, array<string, mixed>>
     */
    public function communes(): array
    {
        if ($this->communes !== null) {
            return $this->communes;
        }

        $cached = null;
        try {
            $cached = cache('yb_communes');
        } catch (Throwable) {
        }

        if (is_array($cached)) {
            return $this->communes = $cached;
        }

        $rows = db_connect()->table('communes c')->select('c.*, r.name AS region_name, r.code AS region_code')
            ->join('regions r', 'r.id = c.region_id')->orderBy('c.name', 'ASC')->get()->getResultArray();
        $this->communes = array_column($rows, null, 'id');

        try {
            cache()->save('yb_communes', $this->communes, 3600);
        } catch (Throwable) {
        }

        return $this->communes;
    }

    /** @return array<string, mixed>|null */
    public function commune(?int $id): ?array
    {
        return $id === null ? null : ($this->communes()[$id] ?? null);
    }

    /** @return array<string, mixed>|null */
    public function communeBySlug(string $slug): ?array
    {
        foreach ($this->communes() as $c) {
            if ($c['slug'] === $slug) {
                return $c;
            }
        }

        return null;
    }

    /**
     * Comunas de una región.
     *
     * @return list<array<string, mixed>>
     */
    public function communesOfRegion(int $regionId): array
    {
        return array_values(array_filter($this->communes(), static fn (array $c): bool => (int) $c['region_id'] === $regionId));
    }

    /**
     * Comunas destacadas (principales ciudades) para accesos rápidos.
     *
     * @return list<array<string, mixed>>
     */
    public function majors(int $limit = 12): array
    {
        return array_slice(array_values(array_filter($this->communes(), static fn (array $c): bool => (bool) $c['is_major'])), 0, $limit);
    }

    /**
     * Autocompletado de comunas (ignora tildes y mayúsculas).
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $query, int $limit = 8): array
    {
        $needle = Text::normalize($query);
        if ($needle === '') {
            return $this->majors($limit);
        }

        $starts   = [];
        $contains = [];
        foreach ($this->communes() as $c) {
            $name = Text::normalize($c['name']);
            if (str_starts_with($name, $needle)) {
                $starts[] = $c;
            } elseif (str_contains($name, $needle)) {
                $contains[] = $c;
            }
        }

        return array_slice([...$starts, ...$contains], 0, $limit);
    }

    /**
     * Busca la comuna mencionada en un texto libre ("casa en San Pedro de la Paz").
     * Prefiere el nombre más largo para evitar coincidencias parciales.
     *
     * @return array<string, mixed>|null
     */
    public function detectInText(string $text): ?array
    {
        if ($this->index === null) {
            $this->index = [];
            foreach ($this->communes() as $id => $c) {
                $this->index[Text::normalize($c['name'])] = (int) $id;
            }
            uksort($this->index, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        }

        $haystack = ' ' . Text::normalize($text) . ' ';

        foreach ($this->index as $name => $id) {
            if (str_contains($haystack, ' ' . $name . ' ')) {
                return $this->communes()[$id];
            }
        }

        return null;
    }

    public function flush(): void
    {
        $this->communes = $this->regions = $this->index = null;

        try {
            cache()->delete('yb_communes');
        } catch (Throwable) {
        }
    }
}
