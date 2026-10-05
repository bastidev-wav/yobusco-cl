<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Listing;
use App\Enums\ListingType;
use App\Libraries\Geo;
use App\Libraries\Text;
use App\Models\ListingModel;

/**
 * Matching Solicitud ↔ Oferta con fórmula configurable.
 *
 * Dimensiones (0-100): categoría, ubicación, presupuesto, disponibilidad y requisitos.
 * El resultado es el promedio ponderado con los pesos de `matching.weights` (editables en
 * Administración y normalizados a 100%). Si la categoría/operación es incompatible el total es 0.
 */
class MatchingService
{
    private const DEFAULT_WEIGHTS = ['category' => 30, 'location' => 25, 'budget' => 20, 'availability' => 10, 'requirements' => 15];

    /** target_kind de la solicitud => tipos de oferta compatibles */
    private const KIND_TYPES = [
        'service'  => [ListingType::SERVICE],
        'product'  => [ListingType::PRODUCT],
        'property' => [ListingType::PROPERTY_SALE, ListingType::PROPERTY_RENT],
        'job'      => [ListingType::JOB],
        'other'    => [ListingType::OTHER, ListingType::PRODUCT, ListingType::SERVICE, ListingType::BUSINESS],
    ];

    /**
     * Pesos normalizados (suman 1.0).
     *
     * @return array<string, float>
     */
    public function weights(): array
    {
        $configured = (array) service('settings')->get('matching.weights', self::DEFAULT_WEIGHTS);
        $weights    = [];
        foreach (self::DEFAULT_WEIGHTS as $key => $default) {
            $weights[$key] = max((float) ($configured[$key] ?? $default), 0.0);
        }

        $sum = array_sum($weights);
        if ($sum <= 0) {
            $weights = self::DEFAULT_WEIGHTS;
            $sum     = array_sum($weights);
        }

        return array_map(static fn ($w): float => $w / $sum, $weights);
    }

    /**
     * Puntúa una oferta frente a una solicitud.
     *
     * @param array<string, mixed>|null $overrideWeights pesos puntuales (para pruebas/simulación)
     *
     * @return array{total: float, breakdown: array<string, float>, compatible: bool}
     */
    public function score(Listing $request, Listing $offer, ?array $overrideWeights = null): array
    {
        $req = db_connect()->table('requests')->where('listing_id', $request->id)->get()->getRowArray() ?? [];

        $category = $this->categoryScore($request, $offer, $req);
        if ($category <= 0.0) {
            return ['total' => 0.0, 'breakdown' => ['category' => 0.0, 'location' => 0.0, 'budget' => 0.0, 'availability' => 0.0, 'requirements' => 0.0], 'compatible' => false];
        }

        $breakdown = [
            'category'     => $category,
            'location'     => $this->locationScore($request, $offer),
            'budget'       => $this->budgetScore($req, $offer),
            'availability' => $this->availabilityScore($req, $offer),
            'requirements' => $this->requirementsScore($request, $offer, $req),
        ];

        $weights = $overrideWeights ?? $this->weights();
        if ($overrideWeights !== null) {
            $sum     = array_sum($weights) ?: 1;
            $weights = array_map(static fn ($w): float => (float) $w / $sum, $weights);
        }

        $total = 0.0;
        foreach ($breakdown as $key => $value) {
            $total += $value * ($weights[$key] ?? 0.0);
        }

        return ['total' => round($total, 1), 'breakdown' => array_map(static fn (float $v): float => round($v, 1), $breakdown), 'compatible' => true];
    }

    /**
     * Mejores ofertas para una solicitud.
     *
     * @return list<array{listing: Listing, score: float, breakdown: array<string, float>}>
     */
    public function offersForRequest(Listing $request, int $limit = 10, float $minScore = 0.0): array
    {
        $req  = db_connect()->table('requests')->where('listing_id', $request->id)->get()->getRowArray() ?? ['target_kind' => 'service'];
        $types = array_map(static fn (ListingType $t): string => $t->value, self::KIND_TYPES[$req['target_kind']] ?? self::KIND_TYPES['other']);

        if (($req['property_operation'] ?? null) === 'buy') {
            $types = [ListingType::PROPERTY_SALE->value];
        } elseif (($req['property_operation'] ?? null) === 'rent') {
            $types = [ListingType::PROPERTY_RENT->value];
        }

        $query = model(ListingModel::class, false)->cardQuery()->publiclyVisible()->whereIn('listings.type', $types)->where('listings.user_id !=', $request->user_id);

        if ($request->category_id !== null) {
            $query->where('listings.category_id', $request->category_id);
        }
        if ($request->region_id !== null) {
            $query->groupStart()->where('listings.region_id', $request->region_id)->orWhere('services.coverage_type', 'country')->groupEnd();
        }

        return $this->rank($query->orderBy('listings.published_at', 'DESC')->findAll(120), fn (Listing $offer): array => $this->score($request, $offer), $limit, $minScore);
    }

    /**
     * Solicitudes abiertas que coinciden con una oferta.
     *
     * @return list<array{listing: Listing, score: float, breakdown: array<string, float>}>
     */
    public function requestsForOffer(Listing $offer, int $limit = 20, float $minScore = 0.0): array
    {
        $kinds = [];
        foreach (self::KIND_TYPES as $kind => $types) {
            foreach ($types as $t) {
                if ($t->value === $offer->type) {
                    $kinds[] = $kind;
                }
            }
        }

        $query = model(ListingModel::class, false)->cardQuery()->publiclyVisible()->where('listings.type', ListingType::REQUEST->value)
            ->where('requests.request_state', 'open')->whereIn('requests.target_kind', $kinds ?: ['other'])->where('listings.user_id !=', $offer->user_id);

        if ($offer->category_id !== null) {
            $query->where('listings.category_id', $offer->category_id);
        }

        return $this->rank($query->orderBy('listings.published_at', 'DESC')->findAll(120), fn (Listing $request): array => $this->score($request, $offer), $limit, $minScore);
    }

    /**
     * Solicitudes abiertas relevantes para un profesional (sus servicios publicados).
     *
     * @return list<array{listing: Listing, score: float, breakdown: array<string, float>}>
     */
    public function leadsFor(int $userId, int $limit = 30): array
    {
        $offers = model(ListingModel::class, false)->cardQuery()->where('listings.user_id', $userId)
            ->whereIn('listings.type', [ListingType::SERVICE->value, ListingType::PRODUCT->value, ListingType::PROPERTY_SALE->value, ListingType::PROPERTY_RENT->value, ListingType::BUSINESS->value])
            ->whereIn('listings.status', ['published', 'paused'])->findAll(20);

        $best = [];
        foreach ($offers as $offer) {
            foreach ($this->requestsForOffer($offer, 40) as $match) {
                $id = $match['listing']->id;
                if (! isset($best[$id]) || $best[$id]['score'] < $match['score']) {
                    $best[$id] = $match + ['offer_id' => $offer->id];
                }
            }
        }

        usort($best, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice(array_values($best), 0, $limit);
    }

    /**
     * Genera avisos de coincidencia al publicarse una solicitud o una oferta (MatchListingJob).
     */
    public function notifyForListing(Listing $listing): int
    {
        $min   = (float) service('settings')->get('matching.min_score', 70);
        $sent  = 0;
        $gate  = service('featureGate');

        if ($listing->isRequest()) {
            $matches = $this->offersForRequest($listing, 15, $min);

            foreach ($matches as $m) {
                $owner = $m['listing']->user_id;
                if (! $gate->canReceiveLeads($owner) || $this->alreadyNotified($owner, 'new_lead', $listing->url())) {
                    continue;
                }
                service('notifications')->notify($owner, 'new_lead', [
                    'title' => 'Nueva solicitud que coincide contigo (' . (int) $m['score'] . '%)',
                    'body'  => (string) $listing->title, 'url' => $listing->url(), 'data' => ['score' => $m['score'], 'request_id' => $listing->id],
                ]);
                db_connect()->table('professional_profiles')->where('user_id', $owner)->set('leads_count', 'leads_count + 1', false)->update();
                service('webhooks')->dispatch($owner, 'lead.matched', ['score' => round((float) $m['score'], 1), 'matched_offer_id' => $m['listing']->id, 'request' => ['id' => $listing->id, 'title' => $listing->title, 'url' => $listing->url()]]);
                $sent++;
            }

            if ($matches !== []) {
                service('notifications')->notify($listing->user_id, 'new_match', [
                    'title' => count($matches) . ' ' . (count($matches) === 1 ? 'oferta coincide' : 'ofertas coinciden') . ' con tu solicitud',
                    'body'  => 'Mejor coincidencia: ' . (int) $matches[0]['score'] . '%. Revísalas y contacta.', 'url' => site_url('cuenta/solicitudes/' . $listing->id . '/coincidencias'),
                ], false);
            }

            return $sent;
        }

        foreach ($this->requestsForOffer($listing, 10, $min) as $m) {
            $owner = $m['listing']->user_id;
            if ($this->alreadyNotified($owner, 'new_match', $listing->url())) {
                continue;
            }
            service('notifications')->notify($owner, 'new_match', [
                'title' => 'Nueva oferta que coincide con tu solicitud (' . (int) $m['score'] . '%)',
                'body'  => (string) $listing->title, 'url' => $listing->url(), 'data' => ['score' => $m['score'], 'offer_id' => $listing->id],
            ]);
            $sent++;
        }

        return $sent;
    }

    // ------------------------------------------------------------------
    // Dimensiones
    // ------------------------------------------------------------------

    /** @param array<string, mixed> $req */
    private function categoryScore(Listing $request, Listing $offer, array $req): float
    {
        $offerType = $offer->typeEnum();
        $kind      = $req['target_kind'] ?? 'service';
        $allowed   = array_map(static fn (ListingType $t): string => $t->value, self::KIND_TYPES[$kind] ?? self::KIND_TYPES['other']);

        if ($offerType === ListingType::REQUEST || ! in_array($offer->type, $allowed, true)) {
            return 0.0;
        }

        $op = $req['property_operation'] ?? null;
        if ($op === 'buy' && $offer->type !== ListingType::PROPERTY_SALE->value) {
            return 0.0;
        }
        if ($op === 'rent' && $offer->type !== ListingType::PROPERTY_RENT->value) {
            return 0.0;
        }

        if ($request->subcategory_id !== null && $request->subcategory_id === $offer->subcategory_id) {
            return 100.0;
        }
        if ($request->category_id !== null && $request->category_id === $offer->category_id) {
            return $request->subcategory_id === null ? 95.0 : 70.0;
        }

        return $request->category_id === null ? 60.0 : 15.0;
    }

    private function locationScore(Listing $request, Listing $offer): float
    {
        if ($request->commune_id === null) {
            return 70.0;
        }
        if ($request->commune_id === $offer->commune_id) {
            return 100.0;
        }

        // Servicios: la cobertura declarada pesa más que la ubicación base.
        if ($offer->type === ListingType::SERVICE->value) {
            $svc = db_connect()->table('services')->where('listing_id', $offer->id)->get()->getRowArray();
            if ($svc !== null) {
                $communes = json_decode((string) ($svc['coverage_communes'] ?? '[]'), true) ?: [];
                if (in_array($request->commune_id, array_map('intval', $communes), true)) {
                    return 100.0;
                }
                if ($svc['coverage_type'] === 'country') {
                    return 82.0;
                }
                if ($svc['coverage_type'] === 'region' && $request->region_id !== null && $request->region_id === $offer->region_id) {
                    return 90.0;
                }
            }
        }

        $a = service('geo')->commune($request->commune_id);
        $b = $offer->commune_id !== null ? service('geo')->commune($offer->commune_id) : null;
        if ($a !== null && $b !== null) {
            if ($a['city'] === $b['city']) {
                return 92.0;
            }
            $km = Geo::distanceKm((float) $a['lat'], (float) $a['lng'], (float) $b['lat'], (float) $b['lng']);

            return match (true) {
                $km <= 8   => 90.0,
                $km <= 20  => 78.0,
                $km <= 45  => 62.0,
                $km <= 100 => 40.0,
                default    => $request->region_id === $offer->region_id ? 35.0 : 12.0,
            };
        }

        return 35.0;
    }

    /** @param array<string, mixed> $req */
    private function budgetScore(array $req, Listing $offer): float
    {
        $min = isset($req['budget_min']) ? service('currency')->toClp((float) $req['budget_min'], $req['budget_currency'] ?? 'CLP') : null;
        $max = isset($req['budget_max']) ? service('currency')->toClp((float) $req['budget_max'], $req['budget_currency'] ?? 'CLP') : null;

        if ($min === null && $max === null) {
            return 100.0;
        }

        $price = $offer->price_clp;
        if ($price === null || in_array($offer->price_mode, ['on_request', 'negotiable'], true)) {
            return 70.0;
        }
        if ($offer->price_mode === 'free') {
            return 100.0;
        }

        if ($max !== null && $price > $max) {
            $over = ($price - $max) / max($max, 1);

            return match (true) {
                $over <= 0.10 => 85.0,
                $over <= 0.25 => 60.0,
                $over <= 0.50 => 30.0,
                default       => 0.0,
            };
        }

        if ($min !== null && $price < $min) {
            return $price < $min * 0.4 ? 65.0 : 95.0;
        }

        return 100.0;
    }

    /** @param array<string, mixed> $req */
    private function availabilityScore(array $req, Listing $offer): float
    {
        $needed = $req['needed_by'] ?? null;
        if ($needed !== null && strtotime((string) $needed) < strtotime('today')) {
            return 0.0;
        }

        if ($offer->type === ListingType::SERVICE->value) {
            $svc = db_connect()->table('services')->where('listing_id', $offer->id)->get()->getRowArray();
            $defined = $svc !== null && (! empty($svc['availability']) || ! empty($svc['availability_text']));

            return $defined ? 100.0 : 75.0;
        }

        if ($offer->isProperty()) {
            $prop = db_connect()->table('properties')->where('listing_id', $offer->id)->get()->getRowArray();
            $from = $prop['available_from'] ?? null;
            if ($needed !== null && $from !== null && strtotime((string) $from) > strtotime((string) $needed)) {
                $months = (strtotime((string) $from) - strtotime((string) $needed)) / (30 * 86400);

                return max(100.0 - $months * 25.0, 20.0);
            }

            return 100.0;
        }

        return 100.0;
    }

    /** @param array<string, mixed> $req */
    private function requirementsScore(Listing $request, Listing $offer, array $req): float
    {
        $checks = [];
        $lines  = json_decode((string) ($req['requirements'] ?? '[]'), true) ?: [];

        if ($lines !== []) {
            $indexed  = (string) (db_connect()->table('listings')->select('search_text')->where('id', $offer->id)->get()->getRowArray()['search_text'] ?? '');
            $haystack = Text::normalize(implode(' ', [(string) $offer->title, (string) $offer->description, implode(' ', $offer->tags ?? [])]) . ' ' . $indexed);
            foreach ($lines as $line) {
                $tokens = array_filter(Text::tokens((string) $line, 4));
                if ($tokens === []) {
                    continue;
                }
                $hit      = count(array_filter($tokens, static fn (string $t): bool => str_contains($haystack, $t)));
                $checks[] = $hit / count($tokens) >= 0.5;
            }
        }

        // Requisitos numéricos de propiedades (atributos req_*).
        if ($offer->isProperty()) {
            $attrs = array_column(db_connect()->table('listing_attributes')->where('listing_id', $request->id)->like('attr_key', 'req_', 'after')->get()->getResultArray(), 'value_num', 'attr_key');
            $prop  = db_connect()->table('properties')->where('listing_id', $offer->id)->get()->getRowArray() ?? [];
            foreach (['req_bedrooms' => 'bedrooms', 'req_bathrooms' => 'bathrooms', 'req_parking' => 'parking_spots'] as $attr => $col) {
                if (isset($attrs[$attr])) {
                    $checks[] = (int) ($prop[$col] ?? 0) >= (int) $attrs[$attr];
                }
            }
            if (isset($attrs['req_area_min'])) {
                $checks[] = (float) ($prop['built_area'] ?? $prop['land_area'] ?? 0) >= (float) $attrs['req_area_min'];
            }
        }

        if ($checks === []) {
            return 100.0;
        }

        return count(array_filter($checks)) / count($checks) * 100.0;
    }

    // ------------------------------------------------------------------

    /**
     * @param list<Listing>                                $candidates
     * @param callable(Listing): array{total: float, breakdown: array<string, float>, compatible: bool} $scorer
     *
     * @return list<array{listing: Listing, score: float, breakdown: array<string, float>}>
     */
    private function rank(array $candidates, callable $scorer, int $limit, float $minScore): array
    {
        $out = [];
        foreach ($candidates as $candidate) {
            $s = $scorer($candidate);
            if ($s['compatible'] && $s['total'] >= $minScore) {
                $out[] = ['listing' => $candidate, 'score' => $s['total'], 'breakdown' => $s['breakdown']];
            }
        }

        usort($out, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($out, 0, $limit);
    }

    private function alreadyNotified(int $userId, string $type, string $url): bool
    {
        return db_connect()->table('notifications')->where(['user_id' => $userId, 'type' => $type, 'url' => $url])->countAllResults() > 0;
    }
}
