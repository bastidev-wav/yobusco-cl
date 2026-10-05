<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ListingStatus;
use App\Enums\ListingType;
use Config\Features;

/**
 * Compuerta de funcionalidades según el plan del usuario.
 * Es el único lugar que decide qué puede hacer cada plan: los controladores solo
 * preguntan `canXxx()` y muestran el motivo/llamado a mejorar de plan.
 */
class FeatureGateService
{
    public function __construct(private readonly ?PlanService $plans = null)
    {
    }

    // ------------------------------------------------------------------
    // Publicaciones
    // ------------------------------------------------------------------

    /**
     * ¿Puede crear/publicar otra publicación? Las solicitudes ("Estoy buscando") no
     * consumen el cupo del plan, pero tienen su propio tope para evitar abuso.
     */
    public function canCreateListing(int $userId, ?ListingType $type = null, ?int $excludeListingId = null): GateResult
    {
        if ($type === ListingType::REQUEST) {
            return $this->canCreateRequest($userId, $excludeListingId);
        }

        $limit = $this->limit($userId, 'max_active_listings');
        if ($this->isUnlimited($limit)) {
            return GateResult::allow(null, 0);
        }

        $used = $this->activeListingsCount($userId, $excludeListingId);
        if ($used >= $limit) {
            return GateResult::deny(
                "Alcanzaste el límite de {$limit} publicaciones activas de tu plan. Pausa o cierra alguna, o mejora tu plan para publicar más.",
                $limit,
                $used,
            );
        }

        return GateResult::allow($limit, $used);
    }

    public function canCreateRequest(int $userId, ?int $excludeListingId = null): GateResult
    {
        $limit = (int) service('settings')->get('listing.max_active_requests', 10);
        $query = db_connect()->table('listings')->where('user_id', $userId)->where('type', ListingType::REQUEST->value)
            ->whereIn('status', ListingStatus::activeValues())->where('deleted_at', null);

        if ($excludeListingId !== null) {
            $query->where('id !=', $excludeListingId);
        }

        $used = $query->countAllResults();

        return $used >= $limit
            ? GateResult::deny("Tienes {$limit} solicitudes activas. Cierra alguna antes de publicar otra.", $limit, $used, false)
            : GateResult::allow($limit, $used);
    }

    public function activeListingsCount(int $userId, ?int $excludeListingId = null): int
    {
        $query = db_connect()->table('listings')->where('user_id', $userId)
            ->where('type !=', ListingType::REQUEST->value)
            ->whereIn('status', ListingStatus::activeValues())->where('deleted_at', null);

        if ($excludeListingId !== null) {
            $query->where('id !=', $excludeListingId);
        }

        return $query->countAllResults();
    }

    public function maxImages(int $userId): int
    {
        return max($this->limit($userId, 'max_images_per_listing'), 1);
    }

    public function listingDurationDays(int $userId): int
    {
        return max($this->limit($userId, 'listing_duration_days'), 1);
    }

    // ------------------------------------------------------------------
    // Visibilidad
    // ------------------------------------------------------------------

    /**
     * ¿Puede destacar una publicación más? (límite de destacadas simultáneas del plan).
     */
    public function canFeatureListing(int $userId, ?int $excludeListingId = null): GateResult
    {
        $limit = $this->limit($userId, 'max_featured_listings');
        if ($this->isUnlimited($limit)) {
            return GateResult::allow(null, 0);
        }

        $query = db_connect()->table('listings')->where('user_id', $userId)->where('deleted_at', null)
            ->groupStart()->where('featured_until >', now_db())->orWhere('promoted_until >', now_db())->orWhere('sponsored_until >', now_db())->groupEnd();
        if ($excludeListingId !== null) {
            $query->where('id !=', $excludeListingId);
        }
        $used = $query->countAllResults();

        return $used >= $limit
            ? GateResult::deny("Tu plan permite {$limit} publicaciones destacadas al mismo tiempo.", $limit, $used)
            : GateResult::allow($limit, $used);
    }

    /** Porcentaje de descuento en promociones del plan. */
    public function promotionDiscountPercent(int $userId): int
    {
        return min(max($this->limit($userId, 'promotion_discount_pct'), 0), 90);
    }

    // ------------------------------------------------------------------
    // Herramientas
    // ------------------------------------------------------------------

    /** Nivel de estadísticas: 0 ninguna, 1 básicas, 2 avanzadas. */
    public function analyticsLevel(int $userId): int
    {
        return $this->limit($userId, 'analytics_level');
    }

    public function canAccessAnalytics(int $userId, int $minLevel = 1): bool
    {
        return $this->analyticsLevel($userId) >= $minLevel;
    }

    public function canCreateBusinessProfile(int $userId): bool
    {
        return $this->flag($userId, 'can_create_business_profile');
    }

    public function canCreateProfessionalProfile(int $userId): bool
    {
        return $this->flag($userId, 'can_create_professional_profile');
    }

    public function canUseAI(int $userId): bool
    {
        return $this->flag($userId, 'can_use_ai');
    }

    /** ¿Recibe avisos automáticos de solicitudes que coinciden con su oferta? */
    public function canReceiveLeads(int $userId): bool
    {
        return $this->flag($userId, 'can_receive_leads');
    }

    public function canRunCampaigns(int $userId): bool
    {
        return $this->flag($userId, 'can_run_campaigns');
    }

    /**
     * Cotizaciones por mes (el plan gratuito permite pocas; los pagos más o ilimitadas).
     */
    public function canSendQuote(int $userId): GateResult
    {
        $limit = $this->limit($userId, 'max_quotes_per_month');
        if ($this->isUnlimited($limit)) {
            return GateResult::allow(null, 0);
        }

        $used = db_connect()->table('quotes')->where('professional_id', $userId)
            ->where('created_at >=', date('Y-m-01 00:00:00'))->countAllResults();

        return $used >= $limit
            ? GateResult::deny("Enviaste las {$limit} cotizaciones mensuales de tu plan. Mejora tu plan para cotizar sin límite.", $limit, $used)
            : GateResult::allow($limit, $used);
    }

    public function maxBranches(int $userId): int
    {
        return $this->limit($userId, 'max_branches');
    }

    public function maxTeamMembers(int $userId): int
    {
        return $this->limit($userId, 'max_team_members');
    }

    // ------------------------------------------------------------------
    // Acceso genérico
    // ------------------------------------------------------------------

    public function limit(int $userId, string $key): int
    {
        return (int) ($this->plans()->featuresForUser($userId)[$key] ?? 0);
    }

    public function flag(int $userId, string $key): bool
    {
        return (bool) ($this->plans()->featuresForUser($userId)[$key] ?? false);
    }

    public function isUnlimited(int $limit): bool
    {
        return $limit === Features::UNLIMITED;
    }

    private function plans(): PlanService
    {
        return $this->plans ?? service('plans');
    }
}
