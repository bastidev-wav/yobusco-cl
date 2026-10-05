<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Libraries\Text;
use App\Services\PropertyService;

/**
 * Construye el "documento de búsqueda" de una publicación: solo datos públicos y
 * normalizados, listo para cualquier motor (MySQL, Meilisearch, OpenSearch...).
 * Nunca incluye coordenadas exactas, dirección privada ni datos personales.
 */
class SearchDocumentBuilder
{
    /**
     * @return array<string, mixed>|null null si la publicación no existe
     */
    public function build(int $listingId): ?array
    {
        $db  = db_connect();
        $row = $db->table('listings l')
            ->select('l.id, l.user_id, l.type, l.status, l.title, l.description, l.tags, l.price, l.currency, l.price_clp, l.price_mode, '
                . 'l.lat, l.lng, l.city, l.published_at, l.featured_until, l.promoted_until, l.sponsored_until, '
                . 'l.category_id, l.subcategory_id, l.commune_id, l.region_id, '
                . 'c.name AS category_name, c.slug AS category_slug, s.name AS subcategory_name, s.slug AS subcategory_slug, '
                . 'm.name AS commune_name, r.name AS region_name')
            ->join('categories c', 'c.id = l.category_id', 'left')
            ->join('subcategories s', 's.id = l.subcategory_id', 'left')
            ->join('communes m', 'm.id = l.commune_id', 'left')
            ->join('regions r', 'r.id = l.region_id', 'left')
            ->where('l.id', $listingId)->get()->getRowArray();

        if ($row === null) {
            return null;
        }

        $tags = json_decode((string) ($row['tags'] ?? '[]'), true) ?: [];

        $attrs = array_column($db->table('listing_attributes')->select('attr_key, attr_value')->where('listing_id', $listingId)->get()->getResultArray(), 'attr_value', 'attr_key');

        $extra = [];
        $prod  = $db->table('products')->where('listing_id', $listingId)->get()->getRowArray();
        if ($prod !== null) {
            $extra[] = trim(($prod['brand'] ?? '') . ' ' . ($prod['model'] ?? ''));
        }

        $property = $db->table('properties')->where('listing_id', $listingId)->get()->getRowArray();
        $featureLabels = [];
        if ($property !== null) {
            $keys = array_column($db->table('property_features')->select('feature_key')->where('listing_id', $listingId)->get()->getResultArray(), 'feature_key');
            foreach ($keys as $key) {
                $featureLabels[] = PropertyService::FEATURES[$key][0] ?? $key;
            }
            $extra[] = ($property['operation'] === 'rent' ? 'arriendo arrendar' : 'venta comprar')
                . ($property['bedrooms'] ? ' ' . $property['bedrooms'] . ' dormitorios' : '')
                . ($property['bathrooms'] ? ' ' . $property['bathrooms'] . ' baños' : '');
        }

        $service = $db->table('services')->where('listing_id', $listingId)->get()->getRowArray();
        if ($service !== null) {
            $extra[] = (string) ($service['includes'] ?? '');
        }

        $request = $db->table('requests')->where('listing_id', $listingId)->get()->getRowArray();
        if ($request !== null) {
            $extra[] = implode(' ', json_decode((string) ($request['requirements'] ?? '[]'), true) ?: []);
            $extra[] = 'busco solicitud necesito';
        }

        $searchText = implode(' ', array_filter([
            $row['description'], $row['category_name'], $row['subcategory_name'], $row['commune_name'], $row['city'], $row['region_name'],
            implode(' ', $tags), implode(' ', array_filter($attrs, 'is_string')), implode(' ', $featureLabels), implode(' ', $extra),
        ], static fn ($v): bool => is_string($v) && trim($v) !== ''));

        return [
            'id' => (int) $row['id'], 'user_id' => (int) $row['user_id'], 'type' => $row['type'], 'status' => $row['status'],
            'title' => (string) $row['title'], 'search_text' => mb_substr(trim($searchText), 0, 60000),
            'category_id' => $row['category_id'] !== null ? (int) $row['category_id'] : null,
            'subcategory_id' => $row['subcategory_id'] !== null ? (int) $row['subcategory_id'] : null,
            'commune_id' => $row['commune_id'] !== null ? (int) $row['commune_id'] : null,
            'region_id' => $row['region_id'] !== null ? (int) $row['region_id'] : null,
            'category' => $row['category_slug'], 'subcategory' => $row['subcategory_slug'],
            'price_clp' => $row['price_clp'] !== null ? (int) $row['price_clp'] : null,
            'lat' => $row['lat'] !== null ? (float) $row['lat'] : null, 'lng' => $row['lng'] !== null ? (float) $row['lng'] : null,
            'tags' => $tags, 'attributes' => $attrs, 'published_at' => $row['published_at'],
            'boost' => [
                'featured_until' => $row['featured_until'], 'promoted_until' => $row['promoted_until'], 'sponsored_until' => $row['sponsored_until'],
            ],
            'normalized_title' => Text::normalize((string) $row['title']),
        ];
    }
}
