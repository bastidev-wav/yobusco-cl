<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ListingType;
use App\Models\CategoryModel;
use App\Models\SubcategoryModel;
use Throwable;

/**
 * Categorías y subcategorías administrables (con caché; se invalida al editar desde Admin).
 */
class CategoryService
{
    private const CACHE_KEY = 'yb_category_tree';

    /** @var list<array<string, mixed>>|null */
    private ?array $tree = null;

    /**
     * Árbol completo: cada categoría con su lista `subs`.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(bool $activeOnly = true): array
    {
        if ($this->tree === null) {
            $cached = null;
            try {
                $cached = cache(self::CACHE_KEY);
            } catch (Throwable) {
            }

            if (is_array($cached)) {
                $this->tree = $cached;
            } else {
                $subs = model(SubcategoryModel::class)->orderBy('position', 'ASC')->findAll();
                $bySubs = [];
                foreach ($subs as $s) {
                    $bySubs[$s['category_id']][] = $s;
                }

                $this->tree = [];
                foreach (model(CategoryModel::class)->orderBy('position', 'ASC')->findAll() as $c) {
                    $c['subs']    = $bySubs[$c['id']] ?? [];
                    $this->tree[] = $c;
                }

                try {
                    cache()->save(self::CACHE_KEY, $this->tree, 300);
                } catch (Throwable) {
                }
            }
        }

        if (! $activeOnly) {
            return $this->tree;
        }

        $out = [];
        foreach ($this->tree as $c) {
            if (! $c['is_active']) {
                continue;
            }
            $c['subs'] = array_values(array_filter($c['subs'], static fn (array $s): bool => (bool) $s['is_active']));
            $out[]     = $c;
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public function category(int|string $idOrSlug, bool $activeOnly = true): ?array
    {
        foreach ($this->tree($activeOnly) as $c) {
            if ((is_int($idOrSlug) && (int) $c['id'] === $idOrSlug) || (is_string($idOrSlug) && $c['slug'] === $idOrSlug)) {
                return $c;
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    public function subcategory(int $id, bool $activeOnly = true): ?array
    {
        foreach ($this->tree($activeOnly) as $c) {
            foreach ($c['subs'] as $s) {
                if ((int) $s['id'] === $id) {
                    return $s + ['category_slug' => $c['slug'], 'category_name' => $c['name']];
                }
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    public function subcategoryBySlug(int $categoryId, string $slug, bool $activeOnly = true): ?array
    {
        $category = $this->category($categoryId, $activeOnly);

        foreach ($category['subs'] ?? [] as $s) {
            if ($s['slug'] === $slug) {
                return $s;
            }
        }

        return null;
    }

    /**
     * Categorías donde puede publicarse un tipo de publicación.
     *
     * @return list<array<string, mixed>>
     */
    public function forType(ListingType $type): array
    {
        return array_values(array_filter(
            $this->tree(),
            static fn (array $c): bool => empty($c['listing_types']) || in_array($type->value, $c['listing_types'], true),
        ));
    }

    /**
     * Subcategorías de una categoría válidas para un tipo (p. ej. "piezas" solo en arriendo).
     *
     * @return list<array<string, mixed>>
     */
    public function subsFor(int $categoryId, ?ListingType $type = null): array
    {
        $category = $this->category($categoryId);
        if ($category === null) {
            return [];
        }

        return array_values(array_filter(
            $category['subs'],
            static fn (array $s): bool => $type === null || empty($s['listing_types']) || in_array($type->value, $s['listing_types'], true),
        ));
    }

    /** ¿La subcategoría pertenece a la categoría y aplica al tipo? */
    public function isValidPair(?int $categoryId, ?int $subcategoryId, ?ListingType $type = null): bool
    {
        if ($categoryId === null) {
            return false;
        }

        $category = $this->category($categoryId);
        if ($category === null) {
            return false;
        }

        if ($type !== null && ! empty($category['listing_types']) && ! in_array($type->value, $category['listing_types'], true)) {
            return false;
        }

        if ($subcategoryId === null) {
            return true;
        }

        foreach ($this->subsFor($categoryId, $type) as $s) {
            if ((int) $s['id'] === $subcategoryId) {
                return true;
            }
        }

        return false;
    }

    public function flush(): void
    {
        $this->tree = null;

        try {
            cache()->delete(self::CACHE_KEY);
        } catch (Throwable) {
        }
    }
}
