<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Listing;
use App\Enums\ListingType;
use App\Libraries\Text;
use App\Models\SearchLogModel;
use App\Services\Search\Intent\SearchIntent;
use App\Services\Search\SearchCriteria;
use App\Services\Search\SearchEngineFactory;
use App\Services\Search\SearchEngineInterface;
use App\Services\Search\SearchResult;

/**
 * Fachada de búsqueda: interpreta la consulta, ejecuta el motor, registra analítica y
 * ofrece sugerencias, similares y bloques para la portada. La aplicación solo conoce
 * SearchEngineInterface, por lo que el motor se puede reemplazar sin tocar nada más.
 */
class SearchService
{
    public function __construct(private readonly ?SearchEngineInterface $engine = null)
    {
    }

    public function engine(): SearchEngineInterface
    {
        return $this->engine ?? (new SearchEngineFactory())->make();
    }

    public function search(SearchCriteria $criteria): SearchResult
    {
        return $this->engine()->search($criteria);
    }

    /**
     * Búsqueda completa desde una URL: intención + filtros + fallback + registro.
     *
     * @param array<string, mixed> $get
     *
     * @return array{criteria: SearchCriteria, result: SearchResult, intent: ?SearchIntent, interpreted: bool, fallback: bool, original_query: string, log_id: ?int}
     */
    public function searchFromRequest(array $get, ?int $userId = null): array
    {
        $criteria  = SearchCriteria::fromArray($get, platform()->perPage);
        $original  = $criteria->query;
        $intent    = null;
        $interpret = false;

        if ($original !== '' && empty($get['sin_interpretar'])) {
            $intent = service('searchIntent')->parse($original);

            if ($intent->hasStructure()) {
                $params   = service('searchIntent')->toParams($intent);
                $explicit = $criteria;
                $merged   = SearchCriteria::fromArray(array_merge($params, array_filter($get, static fn ($v): bool => $v !== '' && $v !== null)) + ['q' => $params['q'] ?? '']);
                // El texto de la caja lo gobierna la intención (queda solo el residual).
                $merged->query = (string) ($params['q'] ?? '');
                // Parámetros explícitos del usuario tienen prioridad sobre los inferidos.
                foreach (['types' => 'type', 'communeId' => 'comuna', 'priceMax' => 'precio_max', 'priceMin' => 'precio_min', 'categoryId' => 'categoria', 'subcategoryId' => 'subcategoria', 'operation' => 'operacion', 'bedroomsMin' => 'dormitorios', 'bathroomsMin' => 'banos'] as $prop => $param) {
                    if (! empty($get[$param])) {
                        $merged->{$prop} = $explicit->{$prop};
                    }
                }
                $merged->page    = $explicit->page;
                $merged->perPage = $explicit->perPage;
                $merged->sort    = $explicit->sort;
                $criteria        = $merged;
                $interpret       = true;
            }
        }

        $result   = $this->search($criteria);
        $fallback = false;

        // La interpretación fue demasiado estricta: se intenta con el texto original sin filtros inferidos.
        if ($result->total === 0 && $interpret) {
            $plain        = SearchCriteria::fromArray(array_diff_key($get, ['sin_interpretar' => 1]) + ['q' => $original]);
            $plain->page  = $criteria->page;
            $alt          = $this->search($plain);

            if ($alt->total > 0) {
                $strictTotal = $result->total;
                $result      = $alt;
                $fallback    = true;
                $criteria    = $plain;
                $interpret   = false;
                $result      = new SearchResult($alt->items, $alt->total, $alt->page, $alt->perPage, true, $alt->engine);
                $logTotal    = $strictTotal;
            }
        }

        $logId = null;
        if ($criteria->page === 1 && ($original !== '' || $criteria->hasFilters())) {
            $logId = $this->log($original !== '' ? $original : '(filtros)', $criteria, $intent, $fallback ? ($logTotal ?? 0) : $result->total, $userId);
        }

        $this->recordImpressions($result);

        return [
            'criteria' => $criteria, 'result' => $result, 'intent' => $interpret ? $intent : null,
            'interpreted' => $interpret, 'fallback' => $fallback, 'original_query' => $original, 'log_id' => $logId,
        ];
    }

    /**
     * Registra la búsqueda (insumo clave: búsquedas sin resultados = demanda sin oferta).
     */
    public function log(string $query, SearchCriteria $criteria, ?SearchIntent $intent, int $results, ?int $userId = null): ?int
    {
        try {
            $id = model(SearchLogModel::class)->insert([
                'user_id' => $userId, 'session_hash' => substr(hash_hmac('sha256', (string) session_id(), (string) config('Encryption')->key), 0, 16),
                'query' => mb_substr($query, 0, 255), 'normalized' => mb_substr(Text::normalize($query), 0, 255),
                'filters' => $criteria->toQueryParams(),
                'intent' => $intent?->hasStructure() ? ['intent' => $intent->intent, 'category' => $intent->categorySlug, 'subcategory' => $intent->subcategorySlug,
                    'commune' => $intent->communeName, 'price_min' => $intent->priceMin, 'price_max' => $intent->priceMax, 'bedrooms' => $intent->bedrooms,
                    'operation' => $intent->operation, 'residual' => $intent->residual] : null,
                'results_count' => $results, 'category_id' => $criteria->categoryId, 'commune_id' => $criteria->communeId,
            ], true);

            service('analytics')->track('search', ['category_id' => $criteria->categoryId, 'commune_id' => $criteria->communeId, 'meta' => ['results' => $results]]);

            return (int) $id;
        } catch (\Throwable $e) {
            log_message('error', 'No se pudo registrar la búsqueda: ' . $e->getMessage());

            return null;
        }
    }

    /** Marca que una búsqueda sin resultados terminó en una solicitud publicada. */
    public function markConverted(int $logId): void
    {
        model(SearchLogModel::class)->update($logId, ['converted_to_request' => 1]);
        service('analytics')->track('request_from_search', ['meta' => ['search_log_id' => $logId]]);
    }

    public function index(int $listingId): void
    {
        $this->engine()->index($listingId);
    }

    /**
     * Sugerencias para el autocompletado del buscador.
     *
     * @return list<array{type: string, label: string, url: string, hint?: string}>
     */
    public function suggest(string $query, int $limit = 8): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return [];
        }

        $needle = Text::normalize($query);
        $out    = [];

        foreach (service('categories')->tree() as $cat) {
            if (str_contains(Text::normalize($cat['name']), $needle)) {
                $out[] = ['type' => 'categoria', 'label' => $cat['name'], 'hint' => 'Categoría', 'url' => $this->categoryUrl($cat['slug'])];
            }
            foreach ($cat['subs'] as $sub) {
                if (str_contains(Text::normalize($sub['name']), $needle)) {
                    $out[] = ['type' => 'categoria', 'label' => $sub['name'], 'hint' => $cat['name'], 'url' => $this->categoryUrl($cat['slug'], $sub['slug'])];
                }
            }
        }

        foreach (service('geo')->search($query, 3) as $commune) {
            $out[] = ['type' => 'comuna', 'label' => $commune['name'], 'hint' => $commune['region_name'], 'url' => site_url('buscar') . '?' . http_build_query(['comuna' => $commune['id']])];
        }

        $popular = db_connect()->table('search_logs')->select('normalized, COUNT(*) AS total')
            ->like('normalized', $needle, 'after')->where('results_count >', 0)->where('created_at >=', now_db(-90 * 86400))
            ->groupBy('normalized')->orderBy('total', 'DESC')->limit(3)->get()->getResultArray();
        foreach ($popular as $row) {
            $out[] = ['type' => 'busqueda', 'label' => $row['normalized'], 'hint' => 'Búsqueda frecuente', 'url' => site_url('buscar') . '?' . http_build_query(['q' => $row['normalized']])];
        }

        $titles = db_connect()->table('listings')->select('id, title, slug')->where('status', 'published')->where('deleted_at', null)
            ->like('title', $query, 'both')->orderBy('published_at', 'DESC')->limit(3)->get()->getResultArray();
        foreach ($titles as $row) {
            $out[] = ['type' => 'publicacion', 'label' => (string) $row['title'], 'hint' => 'Publicación', 'url' => site_url('publicacion/' . $row['slug'] . '-' . $row['id'])];
        }

        return array_slice($out, 0, $limit);
    }

    /**
     * Publicaciones similares (misma subcategoría/tipo, priorizando la misma comuna).
     *
     * @return list<Listing>
     */
    public function similarTo(Listing $listing, int $limit = 6): array
    {
        $criteria            = new SearchCriteria();
        $criteria->types     = [$listing->type];
        $criteria->perPage   = $limit;
        $criteria->excludeId = $listing->id;
        $criteria->sort      = 'recent';

        if ($listing->subcategory_id !== null) {
            $criteria->subcategoryId = $listing->subcategory_id;
        } elseif ($listing->category_id !== null) {
            $criteria->categoryId = $listing->category_id;
        }

        if ($listing->commune_id !== null) {
            $criteria->communeId = $listing->commune_id;
            $result              = $this->search($criteria);
            if (count($result->items) >= min($limit, 3)) {
                return $result->items;
            }
            $criteria->communeId = null;
            $criteria->regionId  = $listing->region_id;
        }

        return $this->search($criteria)->items;
    }

    /**
     * Listados rápidos para la portada.
     *
     * @return list<Listing>
     */
    public function highlights(string $kind, int $limit = 8): array
    {
        $c            = new SearchCriteria();
        $c->perPage   = $limit;
        $c->withTotal = false;   // la portada solo muestra los primeros: no hace falta contar todo

        switch ($kind) {
            case 'featured':
                $c->featuredOnly = true;
                $c->types        = [ListingType::PRODUCT->value, ListingType::SERVICE->value, ListingType::BUSINESS->value, ListingType::OTHER->value, ListingType::JOB->value];
                $c->sort         = 'featured';
                break;
            case 'properties_sale':
                $c->types = [ListingType::PROPERTY_SALE->value];
                $c->sort  = 'featured';
                break;
            case 'properties_rent':
                $c->types = [ListingType::PROPERTY_RENT->value];
                $c->sort  = 'featured';
                break;
            case 'requests':
                $c->types = [ListingType::REQUEST->value];
                $c->sort  = 'recent';
                break;
            default:
                $c->types = [ListingType::PRODUCT->value, ListingType::SERVICE->value];
                $c->sort  = 'recent';
        }

        return $this->search($c)->items;
    }

    private function categoryUrl(string $category, ?string $sub = null): string
    {
        $base = match ($category) {
            'propiedades' => 'propiedades', 'servicios' => 'servicios', 'productos' => 'productos', 'trabajos' => 'trabajos',
            'vehiculos' => 'vehiculos', 'negocios' => 'negocios', default => 'categoria/' . $category,
        };

        return site_url($base . ($sub !== null ? '/' . $sub : ''));
    }

    private function recordImpressions(SearchResult $result): void
    {
        $ids = array_map(static fn (Listing $l): int => $l->id, $result->items);
        if ($ids === []) {
            return;
        }

        try {
            db_connect()->table('listings')->whereIn('id', $ids)->set('impressions_count', 'impressions_count + 1', false)->update();
        } catch (\Throwable) {
            // Las impresiones son métricas: no deben romper la búsqueda.
        }
    }
}
