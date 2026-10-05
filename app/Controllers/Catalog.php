<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Concerns\RendersResults;
use App\Enums\ListingType;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Secciones por categoría administrable: /productos, /servicios/fotografia, /trabajos, /vehiculos...
 * Los tipos de publicación de cada sección vienen de la categoría (no se pueden alterar por URL).
 */
class Catalog extends BaseController
{
    use RendersResults;

    private const MODES = ['productos' => 'products', 'vehiculos' => 'products', 'servicios' => 'services', 'trabajos' => 'jobs', 'negocios' => 'search', 'otros' => 'search'];

    public function section(string $slug, ?string $sub = null): string
    {
        $categories = service('categories');
        $category   = $categories->category($slug);
        if ($category === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $subcategory = null;
        if ($sub !== null) {
            $subcategory = $categories->subcategoryBySlug((int) $category['id'], $sub);
            if ($subcategory === null) {
                throw PageNotFoundException::forPageNotFound();
            }
        }

        // Los pedidos ("Estoy buscando") tienen su propia sección; aquí solo ofertas.
        $types = array_values(array_filter(
            $category['listing_types'] ?: ListingType::values(),
            static fn (string $t): bool => $t !== ListingType::REQUEST->value,
        ));

        $subnav = [['label' => 'Todo ' . mb_strtolower($category['name']), 'url' => site_url($slug), 'active' => $subcategory === null, 'icon' => $category['icon']]];
        foreach ($category['subs'] as $s) {
            $subnav[] = ['label' => $s['name'], 'url' => site_url($slug . '/' . $s['slug']), 'active' => $subcategory !== null && (int) $subcategory['id'] === (int) $s['id'], 'icon' => $s['icon']];
        }

        $title = $subcategory['name'] ?? $category['name'];
        $crumbs = [['label' => $category['name'], 'url' => $subcategory ? site_url($slug) : null]];
        if ($subcategory !== null) {
            $crumbs[] = ['label' => $subcategory['name']];
        }

        return $this->results([
            'title' => $subcategory !== null ? $subcategory['name'] . ' · ' . $category['name'] : $category['name'],
            'subtitle' => $subcategory['description'] ?? $category['description'], 'breadcrumb' => $crumbs,
            'types' => $types, 'categoryId' => (int) $category['id'], 'subcategoryId' => $subcategory ? (int) $subcategory['id'] : null,
            'mode' => self::MODES[$slug] ?? 'search', 'action' => site_url($slug . ($sub ? '/' . $sub : '')), 'subnav' => $subnav,
            'seo' => [
                'title' => $subcategory['seo_title'] ?? $category['seo_title'] ?? $title, 'description' => $subcategory['seo_description'] ?? $category['seo_description'] ?? '',
                'canonical' => site_url($slug . ($sub ? '/' . $sub : '')),
            ],
            'requestPrefill' => $title,
        ]);
    }
}
