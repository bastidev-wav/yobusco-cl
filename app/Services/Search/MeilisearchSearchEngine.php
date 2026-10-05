<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Models\ListingModel;
use RuntimeException;
use Throwable;

/**
 * Motor de búsqueda sobre Meilisearch (https://www.meilisearch.com), por su API REST. Ventajas frente al FULLTEXT de
 * MySQL: tolerancia a errores de tipeo ("bicicelta"), búsqueda mientras se escribe y velocidad con muchas publicaciones.
 *
 * Diseño:
 *  - Solo se indexan publicaciones publicadas y visibles. Las expiradas se ocultan al consultar (filtro expires_ts).
 *  - Cada escritura también actualiza `listings.search_text`, de modo que el motor de base de datos siempre puede
 *    responder: si Meilisearch no está disponible la búsqueda cae a MySQL (se registra el error) en vez de fallar.
 *    Lo mismo para lo que Meilisearch no resuelve bien: orden por valoración, filtros por atributos dinámicos y
 *    consultas de estados no públicos (panel del dueño).
 *  - Meilisearch solo devuelve los ids ordenados; los datos de cada tarjeta salen de la base (siempre actuales) y se
 *    vuelven a validar como visibles.
 *  - El orden por relevancia usa reglas propias (ver rankingRules): a igual relevancia, primero las promocionadas y
 *    luego las más recientes; un orden explícito (precio, cercanía…) manda sobre la relevancia.
 *
 * Instalación y mantenimiento: docs/INTEGRACIONES.md.
 */
class MeilisearchSearchEngine implements SearchEngineInterface
{
    /** Fecha lejana para publicaciones sin vencimiento (2100-01-01). */
    private const NEVER = 4102444800;

    /** Documentos por lote al reindexar. */
    private const BATCH = 500;

    private ?DatabaseSearchEngine $fallback = null;

    public function __construct(
        private readonly string $url = 'http://127.0.0.1:7700',
        private readonly string $apiKey = '',
        private readonly string $index = 'yobusco_listings',
        private readonly int $timeout = 5,
    ) {
    }

    public function name(): string
    {
        return 'meilisearch';
    }

    // ------------------------------------------------------------------
    // Configuración del índice
    // ------------------------------------------------------------------

    /**
     * Ajustes del índice. Todo atributo que se use para filtrar u ordenar debe estar declarado aquí (un test lo verifica).
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return [
            'searchableAttributes' => ['title', 'tags', 'search_text'],
            'filterableAttributes' => [
                'id', 'user_id', 'type', 'category_id', 'subcategory_id', 'region_id', 'commune_id', 'price_clp',
                'operation', 'bedrooms', 'bathrooms', 'parking_spots', 'area', 'item_condition', 'urgency', 'has_images',
                'expires_ts', 'featured_until_ts', 'promoted_until_ts', 'sponsored_until_ts', '_geo',
            ],
            'sortableAttributes' => ['price_clp', 'published_ts', 'promo_tier', '_geo'],
            // "sort" primero: un orden explícito manda; sin él, a igual relevancia gana la promoción y luego la fecha.
            'rankingRules' => ['sort', 'words', 'typo', 'proximity', 'attribute', 'exactness', 'promo_tier:desc', 'published_ts:desc'],
            'stopWords'    => ['de', 'del', 'la', 'las', 'el', 'los', 'en', 'un', 'una', 'unos', 'unas', 'y', 'o', 'a', 'al', 'con', 'sin', 'para', 'por', 'que', 'se', 'su', 'sus', 'mi', 'mis'],
            'pagination'   => ['maxTotalHits' => 20000],
        ];
    }

    // ------------------------------------------------------------------
    // Búsqueda
    // ------------------------------------------------------------------

    public function search(SearchCriteria $criteria): SearchResult
    {
        if ($this->mustDelegate($criteria)) {
            return $this->database()->search($criteria);
        }

        try {
            return $this->searchMeilisearch($criteria);
        } catch (Throwable $e) {
            log_message('error', 'Meilisearch no respondió; se usa la búsqueda en base de datos: ' . $e->getMessage());

            return $this->database()->search($criteria);
        }
    }

    /** ¿Esta consulta la resuelve mejor (o solo) el motor de base de datos? */
    private function mustDelegate(SearchCriteria $c): bool
    {
        return $c->sort === 'rating'              // la valoración del vendedor cambia a diario y vive en la base
            || $c->attributes !== []              // atributos dinámicos por categoría (listing_attributes)
            || $c->statuses !== ['published'];    // el índice solo tiene lo público
    }

    private function searchMeilisearch(SearchCriteria $c): SearchResult
    {
        $payload = [
            'q'                    => $c->query,
            'filter'               => $this->filters($c, time()),
            'page'                 => $c->page,
            'hitsPerPage'          => $c->perPage,
            'attributesToRetrieve' => ['id'],
        ];

        $sort = $this->sort($c);
        if ($sort !== []) {
            $payload['sort'] = $sort;
        }

        $body = $this->request('POST', "/indexes/{$this->index}/search", $payload);
        $ids  = array_map(static fn (array $hit): int => (int) $hit['id'], (array) ($body['hits'] ?? []));

        return new SearchResult($this->hydrate($ids), (int) ($body['totalHits'] ?? count($ids)), $c->page, $c->perPage, false, $this->name());
    }

    /**
     * Filtros de Meilisearch (una lista = todas deben cumplirse). Los valores salen de enteros, decimales y listas
     * cerradas ya validadas por SearchCriteria; los textos se escapan.
     *
     * @return list<string>
     */
    public function filters(SearchCriteria $c, int $now): array
    {
        $f = ["expires_ts > {$now}"];

        if ($c->types !== []) {
            $f[] = 'type IN [' . implode(', ', array_map([$this, 'quote'], $c->types)) . ']';
        }
        foreach ([
            'category_id' => $c->categoryId, 'subcategory_id' => $c->subcategoryId, 'region_id' => $c->regionId, 'commune_id' => $c->communeId, 'user_id' => $c->userId,
        ] as $field => $value) {
            if ($value !== null) {
                $f[] = "{$field} = " . (int) $value;
            }
        }
        if ($c->excludeId !== null) {
            $f[] = 'id != ' . (int) $c->excludeId;
        }
        if ($c->priceMin !== null) {
            $f[] = 'price_clp >= ' . (int) $c->priceMin;
        }
        if ($c->priceMax !== null) {
            $f[] = 'price_clp <= ' . (int) $c->priceMax;
        }
        if ($c->operation !== null) {
            $f[] = 'operation = ' . $this->quote($c->operation);
        }
        foreach (['bedrooms' => $c->bedroomsMin, 'bathrooms' => $c->bathroomsMin, 'parking_spots' => $c->parkingMin] as $field => $min) {
            if ($min !== null) {
                $f[] = "{$field} >= " . (int) $min;
            }
        }
        if ($c->areaMin !== null) {
            $f[] = 'area >= ' . (int) $c->areaMin;
        }
        if ($c->areaMax !== null) {
            $f[] = 'area <= ' . (int) $c->areaMax;
        }
        if ($c->condition !== null) {
            $f[] = 'item_condition = ' . $this->quote($c->condition);
        }
        if ($c->urgency !== null) {
            $f[] = 'urgency = ' . $this->quote($c->urgency);
        }
        if ($c->featuredOnly) {
            $f[] = "(featured_until_ts > {$now} OR promoted_until_ts > {$now} OR sponsored_until_ts > {$now})";
        }
        if ($c->withImages) {
            $f[] = 'has_images = true';
        }
        if ($c->lat !== null && $c->lng !== null && $c->radiusKm !== null) {
            $f[] = sprintf('_geoRadius(%s, %s, %d)', $this->number($c->lat), $this->number($c->lng), $c->radiusKm * 1000);
        }

        return $f;
    }

    /**
     * @return list<string> vacío = relevancia (las reglas del índice desempatan por promoción y fecha)
     */
    public function sort(SearchCriteria $c): array
    {
        return match ($c->sort) {
            'recent'     => ['published_ts:desc'],
            'price_asc'  => ['price_clp:asc', 'published_ts:desc'],
            'price_desc' => ['price_clp:desc', 'published_ts:desc'],
            'featured'   => ['promo_tier:desc', 'published_ts:desc'],
            'distance'   => $c->lat !== null && $c->lng !== null ? [sprintf('_geoPoint(%s, %s):asc', $this->number($c->lat), $this->number($c->lng))] : [],
            default      => [],
        };
    }

    /**
     * Carga las tarjetas desde la base respetando el orden de Meilisearch y descartando lo que ya no sea visible
     * (índice desactualizado por unos segundos).
     *
     * @param list<int> $ids
     *
     * @return list<\App\Entities\Listing>
     */
    private function hydrate(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $byId = [];
        foreach (model(ListingModel::class, false)->cardQuery()->publiclyVisible()->whereIn('listings.id', $ids)->findAll() as $listing) {
            $byId[$listing->id] = $listing;
        }

        $items = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $items[] = $byId[$id];
            }
        }

        return $items;
    }

    // ------------------------------------------------------------------
    // Indexado
    // ------------------------------------------------------------------

    public function index(int $listingId): void
    {
        // Mantiene `search_text` al día para el motor de respaldo.
        $this->database()->index($listingId);

        $document = $this->document($listingId);
        if ($document === null) {
            $this->remove($listingId);

            return;
        }

        $this->request('POST', "/indexes/{$this->index}/documents", [$document], ['primaryKey' => 'id']);
    }

    public function remove(int $listingId): void
    {
        try {
            $this->request('DELETE', "/indexes/{$this->index}/documents/{$listingId}");
        } catch (RuntimeException $e) {
            // Si el índice aún no existe no hay nada que quitar.
            if (! str_contains($e->getMessage(), 'index_not_found') && ! str_contains($e->getMessage(), '404')) {
                throw $e;
            }
        }
    }

    public function reindexAll(): int
    {
        $this->database()->reindexAll();   // actualiza search_text de todo (respaldo)

        $this->request('PATCH', "/indexes/{$this->index}/settings", $this->settings());
        $lastTask = $this->taskUid($this->request('DELETE', "/indexes/{$this->index}/documents"));

        $db    = db_connect();
        $count = 0;
        $last  = 0;

        do {
            $ids = array_column($db->table('listings')->select('id')->where('id >', $last)->where('status', 'published')->where('deleted_at', null)->orderBy('id')->limit(self::BATCH)->get()->getResultArray(), 'id');

            $documents = [];
            foreach ($ids as $id) {
                $last     = (int) $id;
                $document = $this->document((int) $id);
                if ($document !== null) {
                    $documents[] = $document;
                }
            }

            if ($documents !== []) {
                $lastTask = $this->taskUid($this->request('POST', "/indexes/{$this->index}/documents", $documents, ['primaryKey' => 'id']));
                $count   += count($documents);
            }
        } while ($ids !== []);

        if ($lastTask !== null) {
            $this->waitForTask($lastTask);   // las tareas se ejecutan en orden: si la última terminó, terminaron todas
        }

        return $count;
    }

    /**
     * Documento de una publicación, o null si no debe estar en el índice (no publicada o eliminada).
     *
     * @return array<string, mixed>|null
     */
    public function document(int $listingId): ?array
    {
        $base = (new SearchDocumentBuilder())->build($listingId);
        if ($base === null || $base['status'] !== 'published') {
            return null;
        }

        $db  = db_connect();
        $row = $db->table('listings')->select('deleted_at, expires_at')->where('id', $listingId)->get()->getRowArray();
        if ($row === null || $row['deleted_at'] !== null) {
            return null;
        }

        $property = $db->table('properties')->select('operation, bedrooms, bathrooms, parking_spots, built_area, land_area')->where('listing_id', $listingId)->get()->getRowArray();
        $product  = $db->table('products')->select('item_condition')->where('listing_id', $listingId)->get()->getRowArray();
        $request  = $db->table('requests')->select('urgency')->where('listing_id', $listingId)->get()->getRowArray();

        $boost    = $base['boost'];
        $featured = $this->timestamp($boost['featured_until'] ?? null);
        $promoted = $this->timestamp($boost['promoted_until'] ?? null);
        $sponsored = $this->timestamp($boost['sponsored_until'] ?? null);
        $now      = time();

        $area = $property !== null ? ($property['built_area'] ?? $property['land_area']) : null;

        $document = [
            'id'                => $base['id'],
            'user_id'           => $base['user_id'],
            'type'              => $base['type'],
            'title'             => $base['title'],
            'search_text'       => mb_substr((string) $base['search_text'], 0, 20000),
            'tags'              => array_values(array_filter((array) $base['tags'], 'is_string')),
            'category_id'       => $base['category_id'],
            'subcategory_id'    => $base['subcategory_id'],
            'region_id'         => $base['region_id'],
            'commune_id'        => $base['commune_id'],
            'price_clp'         => $base['price_clp'],
            'operation'         => $property['operation'] ?? null,
            'bedrooms'          => $property !== null && $property['bedrooms'] !== null ? (int) $property['bedrooms'] : null,
            'bathrooms'         => $property !== null && $property['bathrooms'] !== null ? (int) $property['bathrooms'] : null,
            'parking_spots'     => $property !== null && $property['parking_spots'] !== null ? (int) $property['parking_spots'] : null,
            'area'              => $area !== null ? (float) $area : null,
            'item_condition'    => $product['item_condition'] ?? null,
            'urgency'           => $request['urgency'] ?? null,
            'has_images'        => $db->table('listing_images')->where('listing_id', $listingId)->countAllResults() > 0,
            'published_ts'      => $this->timestamp($base['published_at']) ?? 0,
            'expires_ts'        => $this->timestamp($row['expires_at']) ?? self::NEVER,
            'featured_until_ts' => $featured ?? 0,
            'promoted_until_ts' => $promoted ?? 0,
            'sponsored_until_ts' => $sponsored ?? 0,
            // Nivel de promoción al momento de indexar (igual al del motor SQL); PromotionService::expireDue reindexa al vencer.
            'promo_tier'        => (($promoted ?? 0) > $now || ($sponsored ?? 0) > $now) ? 3 : (($featured ?? 0) > $now ? 1.5 : 0),
        ];

        if ($base['lat'] !== null && $base['lng'] !== null) {
            $document['_geo'] = ['lat' => (float) $base['lat'], 'lng' => (float) $base['lng']];   // coordenada PÚBLICA (aproximada)
        }

        return $document;
    }

    // ------------------------------------------------------------------
    // HTTP
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed>|list<mixed>|null $json
     * @param array<string, string>                 $query
     *
     * @return array<string, mixed> cuerpo JSON de la respuesta
     */
    private function request(string $method, string $path, ?array $json = null, array $query = []): array
    {
        $client  = service('curlrequest', ['timeout' => $this->timeout, 'http_errors' => false]);
        $headers = ['Accept' => 'application/json'];
        if ($this->apiKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->apiKey;
        }

        $options = ['headers' => $headers];
        if ($json !== null) {
            $options['json'] = $json;
        }
        if ($query !== []) {
            $options['query'] = $query;
        }

        $response = $client->request($method, rtrim($this->url, '/') . $path, $options);
        $status   = (int) $response->getStatusCode();
        $body     = json_decode((string) $response->getBody(), true);
        $body     = is_array($body) ? $body : [];

        if ($status >= 400) {
            throw new RuntimeException("Meilisearch {$method} {$path} respondió {$status}: " . ($body['message'] ?? $body['code'] ?? 'sin detalle'));
        }

        return $body;
    }

    /** @param array<string, mixed> $body */
    private function taskUid(array $body): ?int
    {
        return isset($body['taskUid']) ? (int) $body['taskUid'] : null;
    }

    private function waitForTask(int $uid, int $timeoutSeconds = 120): void
    {
        $deadline = time() + $timeoutSeconds;

        do {
            $task   = $this->request('GET', "/tasks/{$uid}");
            $status = (string) ($task['status'] ?? '');

            if ($status === 'succeeded') {
                return;
            }
            if (in_array($status, ['failed', 'canceled'], true)) {
                throw new RuntimeException("La tarea {$uid} de Meilisearch terminó como {$status}: " . ($task['error']['message'] ?? 'sin detalle'));
            }

            usleep(300000);
        } while (time() < $deadline);

        throw new RuntimeException("La tarea {$uid} de Meilisearch no terminó en {$timeoutSeconds} s.");
    }

    // ------------------------------------------------------------------
    // Utilidades
    // ------------------------------------------------------------------

    private function database(): DatabaseSearchEngine
    {
        return $this->fallback ??= new DatabaseSearchEngine();
    }

    private function quote(string $value): string
    {
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
    }

    private function timestamp(mixed $datetime): ?int
    {
        if ($datetime === null || $datetime === '' || $datetime === '0000-00-00 00:00:00') {
            return null;
        }

        $time = strtotime((string) $datetime);

        return $time === false ? null : $time;
    }
}
