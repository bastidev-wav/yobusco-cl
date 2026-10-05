<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Concerns\RendersResults;
use App\Enums\ListingType;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Módulo inmobiliario: /propiedades, /propiedades/venta/casas, /propiedades/arriendo/departamentos
 * y las solicitudes de propiedad ("Busco casa para arrendar").
 */
class Properties extends BaseController
{
    use RendersResults;

    public function index(): string
    {
        return $this->render(null, null);
    }

    public function operation(string $operation, ?string $type = null): string
    {
        return $this->render($operation, $type);
    }

    public function requests(): string
    {
        $category = service('categories')->category('propiedades');
        if ($category === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->results([
            'title' => 'Personas que buscan propiedad', 'subtitle' => 'Solicitudes de compra y arriendo. Si tienes una propiedad que coincide, envía tu propuesta.',
            'breadcrumb' => [['label' => 'Propiedades', 'url' => site_url('propiedades')], ['label' => 'Solicitudes']],
            'types' => [ListingType::REQUEST->value], 'categoryId' => (int) $category['id'], 'mode' => 'requests', 'action' => site_url('propiedades/solicitudes'),
            'seo' => ['title' => 'Solicitudes de propiedades: busco casa o departamento', 'description' => 'Personas que buscan casas, departamentos y terrenos en Chile. Responde con tu propiedad.'],
            'requestPrefill' => 'Busco propiedad',
        ]);
    }

    private function render(?string $operation, ?string $typeSlug): string
    {
        $categories = service('categories');
        $category   = $categories->category('propiedades');
        if ($category === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $listingTypes = match ($operation) {
            'venta'    => [ListingType::PROPERTY_SALE],
            'arriendo' => [ListingType::PROPERTY_RENT],
            default    => [ListingType::PROPERTY_SALE, ListingType::PROPERTY_RENT],
        };
        $types = array_map(static fn (ListingType $t): string => $t->value, $listingTypes);

        $sub = null;
        if ($typeSlug !== null) {
            $sub = $categories->subcategoryBySlug((int) $category['id'], $typeSlug);
            if ($sub === null || (! empty($sub['listing_types']) && array_intersect($types, $sub['listing_types']) === [])) {
                throw PageNotFoundException::forPageNotFound();
            }
        }

        $base   = 'propiedades' . ($operation ? '/' . $operation : '');
        $opName = $operation === 'venta' ? 'en venta' : ($operation === 'arriendo' ? 'en arriendo' : 'en venta y arriendo');

        $subnav = [['label' => 'Todas', 'url' => site_url($base), 'active' => $sub === null, 'icon' => 'fa-solid fa-house']];
        foreach ($category['subs'] as $s) {
            if (! empty($s['listing_types']) && array_intersect($types, $s['listing_types']) === []) {
                continue;
            }
            $subnav[] = ['label' => $s['name'], 'url' => site_url('propiedades/' . ($operation ?? 'venta') . '/' . $s['slug']), 'active' => $sub !== null && (int) $sub['id'] === (int) $s['id'], 'icon' => $s['icon']];
        }

        $crumbs = [['label' => 'Propiedades', 'url' => $operation ? site_url('propiedades') : null]];
        if ($operation !== null) {
            $crumbs[] = ['label' => ucfirst($operation), 'url' => $sub ? site_url('propiedades/' . $operation) : null];
        }
        if ($sub !== null) {
            $crumbs[] = ['label' => $sub['name']];
        }

        $title = ($sub['name'] ?? 'Propiedades') . ' ' . $opName;

        return $this->results([
            'title' => $title, 'subtitle' => 'Encuentra tu próximo hogar: filtra por comuna, precio, dormitorios y superficie.',
            'breadcrumb' => $crumbs, 'types' => $types, 'categoryId' => (int) $category['id'], 'subcategoryId' => $sub ? (int) $sub['id'] : null,
            'mode' => 'properties', 'action' => site_url($base . ($typeSlug ? '/' . $typeSlug : '')), 'subnav' => $subnav,
            'seo' => [
                'title' => $title . ' en Chile', 'description' => 'Publicaciones de ' . mb_strtolower($sub['name'] ?? 'propiedades') . ' ' . $opName . ' en todo Chile. Compara precios y contacta directo.',
                'canonical' => site_url($base . ($typeSlug ? '/' . $typeSlug : '')),
            ],
            'requestPrefill' => 'Busco ' . mb_strtolower($sub['name'] ?? 'propiedad') . ($operation === 'arriendo' ? ' para arrendar' : ($operation === 'venta' ? ' para comprar' : '')),
        ]);
    }
}
