<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Listing;
use App\Models\ListingModel;
use App\Models\ListingPromotionModel;
use Config\Features;

/**
 * Visibilidad pagada con créditos: destacada (featured), promocionada (promoted) y
 * patrocinada (sponsored), con fecha de inicio y fin. Los descuentos dependen del plan.
 */
class PromotionService
{
    public const KINDS = [
        'featured'  => ['label' => 'Destacada',     'icon' => 'fa-solid fa-star',          'help' => 'Insignia y mayor presencia en listados de su categoría.', 'column' => 'featured_until'],
        'promoted'  => ['label' => 'Promocionada',  'icon' => 'fa-solid fa-arrow-trend-up', 'help' => 'Sube posiciones en resultados de búsqueda.',            'column' => 'promoted_until'],
        'sponsored' => ['label' => 'Patrocinada',   'icon' => 'fa-solid fa-bullhorn',      'help' => 'Aparece en espacios patrocinados de portada y búsqueda (etiquetada).', 'column' => 'sponsored_until'],
    ];

    /** @return array<string, int> créditos por día, configurables en Administración */
    public function costsPerDay(): array
    {
        $defaults = config(Features::class)->promotionCostPerDay;
        $settings = service('settings');

        return [
            'featured'  => (int) $settings->get('promo.cost_featured', $defaults['featured']),
            'promoted'  => (int) $settings->get('promo.cost_promoted', $defaults['promoted']),
            'sponsored' => (int) $settings->get('promo.cost_sponsored', $defaults['sponsored']),
        ];
    }

    /**
     * Cotiza una promoción para un usuario (aplica el descuento de su plan).
     *
     * @return array{base: int, discount_pct: int, cost: int, per_day: int}
     */
    public function quote(int $userId, string $kind, int $days): array
    {
        $perDay   = $this->costsPerDay()[$kind] ?? 0;
        $base     = $perDay * $days;
        $discount = service('featureGate')->promotionDiscountPercent($userId);
        $cost     = (int) max(ceil($base * (100 - $discount) / 100), $base > 0 ? 1 : 0);

        return ['base' => $base, 'discount_pct' => $discount, 'cost' => $cost, 'per_day' => $perDay];
    }

    /**
     * @return array{ok: bool, error?: string, cost?: int, ends_at?: string}
     */
    public function purchase(int $userId, Listing $listing, string $kind, int $days): array
    {
        if (! isset(self::KINDS[$kind])) {
            return ['ok' => false, 'error' => 'Tipo de promoción inválido.'];
        }

        if (! in_array($days, config(Features::class)->promotionDurations, true)) {
            return ['ok' => false, 'error' => 'Duración de promoción inválida.'];
        }

        if (! $listing->isOwnedBy($userId)) {
            return ['ok' => false, 'error' => 'Solo puedes promocionar tus propias publicaciones.'];
        }

        if (! $listing->isPublished()) {
            return ['ok' => false, 'error' => 'La publicación debe estar publicada para promocionarla.'];
        }

        $gate = service('featureGate')->canFeatureListing($userId, $listing->id);
        if (! $gate->allowed && ! $listing->hasPromotion()) {
            return ['ok' => false, 'error' => $gate->reason];
        }

        $quote = $this->quote($userId, $kind, $days);
        if (! service('credits')->spend($userId, $quote['cost'], 'Promoción ' . self::KINDS[$kind]['label'] . ' · ' . $days . ' días', 'listing', $listing->id)) {
            return ['ok' => false, 'error' => 'No tienes créditos suficientes. Necesitas ' . $quote['cost'] . '.'];
        }

        // Si ya está activa de ese tipo, se extiende desde el vencimiento actual.
        $column  = self::KINDS[$kind]['column'];
        $current = $listing->raw($column);
        $startTs = ($current !== null && strtotime((string) $current) > time()) ? strtotime((string) $current) : time();
        $endsAt  = date('Y-m-d H:i:s', $startTs + $days * 86400);

        model(ListingModel::class)->update($listing->id, [$column => $endsAt]);
        model(ListingPromotionModel::class)->insert([
            'listing_id' => $listing->id, 'user_id' => $userId, 'kind' => $kind,
            'starts_at' => date('Y-m-d H:i:s', $startTs), 'ends_at' => $endsAt,
            'credits_spent' => $quote['cost'], 'status' => 'active',
        ]);

        service('audit')->log('listing_promoted', 'listing', $listing->id, [], ['kind' => $kind, 'days' => $days, 'credits' => $quote['cost']], [], $userId);
        service('analytics')->track('purchase', ['user_id' => $userId, 'listing_id' => $listing->id, 'value' => $quote['cost'], 'meta' => ['kind' => $kind, 'type' => 'credits']]);

        return ['ok' => true, 'cost' => $quote['cost'], 'ends_at' => $endsAt];
    }

    /** Marca como finalizadas las promociones vencidas (comando programado). */
    public function expireDue(): int
    {
        $db = db_connect();

        // Su nivel de promoción vive en el índice de búsqueda: al vencer hay que reindexar esas publicaciones.
        $expired = array_column($db->table('listing_promotions')->select('listing_id')->where('status', 'active')->where('ends_at <=', now_db())->get()->getResultArray(), 'listing_id');

        $db->table('listing_promotions')->where('status', 'active')->where('ends_at <=', now_db())
            ->update(['status' => 'ended']);
        $ended = $db->affectedRows();

        foreach (array_unique($expired) as $listingId) {
            service('queue')->dispatch(\App\Jobs\IndexListingJob::class, ['listing_id' => (int) $listingId], 'search');
        }

        return $ended;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function history(int $listingId): array
    {
        return model(ListingPromotionModel::class)->where('listing_id', $listingId)->orderBy('id', 'DESC')->findAll(20);
    }
}
