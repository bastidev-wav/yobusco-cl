<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Libraries\Geo;
use App\Libraries\Text;
use App\Models\ListingModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Motor de búsqueda sobre MySQL 8 / MariaDB usando índices FULLTEXT.
 *
 * - Texto: modo BOOLEAN con prefijos (`+casa* +concepcion*`); tokens cortos con LIKE.
 *   Si no hay resultados exigiendo todas las palabras, se relaja a "cualquiera" (relaxed).
 * - Relevancia: título (x3) + texto indexado, más un bono por promoción/destacado.
 * - Filtros: tipo, categoría, ubicación, precio (CLP), distancia (Haversine), atributos.
 */
class DatabaseSearchEngine implements SearchEngineInterface
{
    /** Palabras vacías en español que no aportan a la búsqueda. */
    private const STOPWORDS = [
        'de', 'del', 'la', 'las', 'el', 'los', 'en', 'un', 'una', 'unos', 'unas', 'y', 'o', 'a', 'al', 'con', 'sin', 'para',
        'por', 'que', 'se', 'su', 'sus', 'mi', 'mis', 'es', 'son', 'me', 'te', 'lo', 'le', 'les', 'hay', 'busco', 'necesito',
        'quiero', 'ofrezco', 'vendo', 'como', 'muy', 'mas', 'menos', 'cerca', 'sobre', 'entre',
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function name(): string
    {
        return 'database';
    }

    public function search(SearchCriteria $c): SearchResult
    {
        $result = $this->run($c, false);

        // Sin resultados exigiendo todas las palabras: se intenta con "cualquiera de ellas".
        if ($result->total === 0 && $c->hasTextQuery() && count($this->tokens($c->query)) > 1) {
            $relaxed = $this->run($c, true);
            if ($relaxed->total > 0) {
                return $relaxed;
            }
        }

        return $result;
    }

    public function index(int $listingId): void
    {
        $doc = (new SearchDocumentBuilder())->build($listingId);
        if ($doc === null) {
            return;
        }

        // Para este motor el "índice" es la columna `search_text` (con FULLTEXT en MySQL).
        $this->db->table('listings')->where('id', $listingId)->update(['search_text' => $doc['search_text']]);
    }

    public function remove(int $listingId): void
    {
        // El motor de base de datos consulta la propia tabla: nada que quitar.
    }

    public function reindexAll(): int
    {
        $count = 0;
        $last  = 0;

        do {
            $ids = array_column($this->db->table('listings')->select('id')->where('id >', $last)->where('deleted_at', null)->orderBy('id')->limit(200)->get()->getResultArray(), 'id');
            foreach ($ids as $id) {
                $this->index((int) $id);
                $count++;
                $last = (int) $id;
            }
        } while ($ids !== []);

        return $count;
    }

    // ------------------------------------------------------------------

    private function run(SearchCriteria $c, bool $relaxed): SearchResult
    {
        $model = model(ListingModel::class, false)->cardQuery();
        $now   = $this->db->escape(now_db());

        [$relevanceSql, $distanceSql] = $this->filter($model, $c, $relaxed);

        // El total se cuenta con una consulta LIVIANA (sin los JOIN de presentación) y se puede omitir (portada, destacados).
        $total = $c->withTotal ? $this->total($c, $relaxed) : null;

        // Orden
        $tier = "(CASE WHEN listings.promoted_until > {$now} OR listings.sponsored_until > {$now} THEN 3 WHEN listings.featured_until > {$now} THEN 1.5 ELSE 0 END)";
        $model->select($tier . ' AS promo_tier', false);
        if ($relevanceSql !== null) {
            $model->select($relevanceSql . ' AS relevance', false);
        }
        if ($distanceSql !== null) {
            $model->select($distanceSql . ' AS distance_km', false);
        }

        match ($c->sort) {
            'recent'     => $model->orderBy('listings.published_at', 'DESC', false),
            'price_asc'  => $model->orderBy('listings.price_clp IS NULL', 'ASC', false)->orderBy('listings.price_clp', 'ASC'),
            'price_desc' => $model->orderBy('listings.price_clp IS NULL', 'ASC', false)->orderBy('listings.price_clp', 'DESC'),
            'rating'     => $model->orderBy('COALESCE(up.rating_avg, 0)', 'DESC', false)->orderBy('COALESCE(up.rating_count, 0)', 'DESC', false),
            'distance'   => $model->orderBy('distance_km', 'ASC', false),
            'featured'   => $model->orderBy('promo_tier', 'DESC', false),
            default      => $relevanceSql !== null
                ? $model->orderBy('(relevance + promo_tier)', 'DESC', false)
                : $model->orderBy('promo_tier', 'DESC', false),
        };
        $model->orderBy('listings.published_at', 'DESC', false)->orderBy('listings.id', 'DESC', false);

        $items = $total === 0 ? [] : $model->findAll($c->perPage, $c->offset());
        $total ??= count($items);   // sin total pedido: basta saber si hay resultados

        return new SearchResult($items, $total, $c->page, $c->perPage, $relaxed && $total > 0, $this->name());
    }

    /**
     * Aplica todos los filtros de los criterios (visibilidad, tipo, ubicación, precio, atributos, distancia y texto).
     * Se usa sobre la consulta "tarjeta" y sobre la de conteo, para que ambas cuenten exactamente lo mismo.
     *
     * @return array{0: ?string, 1: ?string} expresión de relevancia y de distancia (si corresponden)
     */
    private function filter(ListingModel $model, SearchCriteria $c, bool $relaxed): array
    {
        // Visibilidad
        if ($c->statuses === ['published']) {
            $model->publiclyVisible();
        } else {
            $model->whereIn('listings.status', $c->statuses);
        }

        if ($c->userId !== null) {
            $model->where('listings.user_id', $c->userId);
        }
        if ($c->excludeId !== null) {
            $model->where('listings.id !=', $c->excludeId);
        }
        if ($c->types !== []) {
            $model->whereIn('listings.type', $c->types);
        }
        if ($c->categoryId !== null) {
            $model->where('listings.category_id', $c->categoryId);
        }
        if ($c->subcategoryId !== null) {
            $model->where('listings.subcategory_id', $c->subcategoryId);
        }
        if ($c->regionId !== null) {
            $model->where('listings.region_id', $c->regionId);
        }
        if ($c->communeId !== null) {
            $model->where('listings.commune_id', $c->communeId);
        }
        if ($c->priceMin !== null) {
            $model->where('listings.price_clp >=', $c->priceMin);
        }
        if ($c->priceMax !== null) {
            $model->where('listings.price_clp <=', $c->priceMax);
        }
        if ($c->operation !== null) {
            $model->where('properties.operation', $c->operation);
        }
        if ($c->bedroomsMin !== null) {
            $model->where('properties.bedrooms >=', $c->bedroomsMin);
        }
        if ($c->bathroomsMin !== null) {
            $model->where('properties.bathrooms >=', $c->bathroomsMin);
        }
        if ($c->parkingMin !== null) {
            $model->where('properties.parking_spots >=', $c->parkingMin);
        }
        if ($c->areaMin !== null) {
            $model->where('COALESCE(properties.built_area, properties.land_area) >= ' . (int) $c->areaMin, null, false);
        }
        if ($c->areaMax !== null) {
            $model->where('COALESCE(properties.built_area, properties.land_area) <= ' . (int) $c->areaMax, null, false);
        }
        if ($c->condition !== null) {
            $model->where('products.item_condition', $c->condition);
        }
        if ($c->urgency !== null) {
            $model->where('requests.urgency', $c->urgency);
        }
        if ($c->featuredOnly) {
            $model->groupStart()->where('listings.featured_until >', now_db())->orWhere('listings.promoted_until >', now_db())->orWhere('listings.sponsored_until >', now_db())->groupEnd();
        }
        if ($c->withImages) {
            $model->where('EXISTS (SELECT 1 FROM listing_images lix WHERE lix.listing_id = listings.id)', null, false);
        }

        foreach ($c->attributes as $key => $value) {
            $k = $this->db->escape($key);
            if (is_array($value)) {
                $cond = [];
                if (isset($value['min'])) {
                    $cond[] = 'la.value_num >= ' . (float) $value['min'];
                }
                if (isset($value['max'])) {
                    $cond[] = 'la.value_num <= ' . (float) $value['max'];
                }
                if ($cond !== []) {
                    $model->where("EXISTS (SELECT 1 FROM listing_attributes la WHERE la.listing_id = listings.id AND la.attr_key = {$k} AND " . implode(' AND ', $cond) . ')', null, false);
                }
            } else {
                $v = $this->db->escape($value);
                $model->where("EXISTS (SELECT 1 FROM listing_attributes la WHERE la.listing_id = listings.id AND la.attr_key = {$k} AND la.attr_value = {$v})", null, false);
            }
        }

        // Distancia
        $distanceSql = null;
        if ($c->lat !== null && $c->lng !== null && $c->radiusKm !== null) {
            $box         = Geo::boundingBox($c->lat, $c->lng, (float) $c->radiusKm);
            $distanceSql = Geo::distanceSql('listings.lat', 'listings.lng', $c->lat, $c->lng);
            $model->where('listings.lat BETWEEN ' . $box['minLat'] . ' AND ' . $box['maxLat'], null, false)
                ->where('listings.lng BETWEEN ' . $box['minLng'] . ' AND ' . $box['maxLng'], null, false)
                ->where($distanceSql . ' <= ' . (float) $c->radiusKm, null, false);
        }

        // Texto
        $relevanceSql = null;
        if ($c->hasTextQuery()) {
            $relevanceSql = $this->applyText($model, $c->query, $relaxed);
        }

        return [$relevanceSql, $distanceSql];
    }

    /**
     * Total de resultados. Cuenta SOLO sobre `listings` (más las tablas que los filtros usan): con los JOIN de presentación
     * (vendedor, perfil, categorías, tipo…) el optimizador no puede usar el índice de cobertura y recorre toda la tabla.
     * El resultado se guarda unos segundos (`platform.searchCountCacheSeconds`) para que paginar u ordenar la misma
     * búsqueda no vuelva a contar.
     */
    private function total(SearchCriteria $c, bool $relaxed): int
    {
        $ttl = (int) platform()->searchCountCacheSeconds;
        $key = 'search.total.' . md5(serialize([$relaxed] + array_diff_key(get_object_vars($c), array_flip(['sort', 'page', 'perPage', 'withTotal']))));

        if ($ttl > 0 && ($cached = cache($key)) !== null) {
            return (int) $cached;
        }

        $count = model(ListingModel::class, false);
        if ($c->operation !== null || $c->bedroomsMin !== null || $c->bathroomsMin !== null || $c->parkingMin !== null || $c->areaMin !== null || $c->areaMax !== null) {
            $count->join('properties', 'properties.listing_id = listings.id', 'left');
        }
        if ($c->condition !== null) {
            $count->join('products', 'products.listing_id = listings.id', 'left');
        }
        if ($c->urgency !== null) {
            $count->join('requests', 'requests.listing_id = listings.id', 'left');
        }

        $this->filter($count, $c, $relaxed);
        $total = (int) $count->countAllResults();

        if ($ttl > 0) {
            cache()->save($key, $total, $ttl);
        }

        return $total;
    }

    /**
     * Aplica el filtro de texto y devuelve la expresión SQL de relevancia (o null).
     */
    private function applyText(ListingModel $model, string $query, bool $relaxed): ?string
    {
        $tokens = $this->tokens($query);
        if ($tokens === []) {
            return null;
        }

        $long  = array_filter($tokens, static fn (string $t): bool => strlen($t) >= 3);
        $short = array_filter($tokens, static fn (string $t): bool => strlen($t) < 3);
        $sql   = null;

        if ($long !== []) {
            $boolean = implode(' ', array_map(static fn (string $t): string => ($relaxed ? '' : '+') . $t . '*', $long));
            $against = $this->db->escape($boolean);

            $model->where("MATCH(listings.title, listings.search_text) AGAINST({$against} IN BOOLEAN MODE)", null, false);
            $sql = "(MATCH(listings.title) AGAINST({$against} IN BOOLEAN MODE) * 3 + MATCH(listings.title, listings.search_text) AGAINST({$against} IN BOOLEAN MODE))";
        }

        if ($short !== [] && ! $relaxed) {
            foreach ($short as $token) {
                $like = $this->db->escapeLikeString($token);
                $model->where("(listings.title LIKE '%{$like}%' OR listings.search_text LIKE '%{$like}%')", null, false);
            }
        }

        return $sql ?? '0';
    }

    /**
     * Tokens limpios, sin tildes ni palabras vacías, con singularización básica.
     *
     * @return list<string>
     */
    private function tokens(string $query): array
    {
        $out = [];
        foreach (Text::tokens($query, 1) as $token) {
            if (in_array($token, self::STOPWORDS, true)) {
                continue;
            }
            if (strlen($token) > 4 && str_ends_with($token, 'es') && ! str_ends_with($token, 'ies')) {
                $token = substr($token, 0, -2);
            } elseif (strlen($token) > 3 && str_ends_with($token, 's')) {
                $token = substr($token, 0, -1);
            }
            $out[] = $token;
        }

        return array_values(array_unique($out));
    }
}
