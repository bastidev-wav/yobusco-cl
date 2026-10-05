<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AdModel;

/**
 * Publicidad discreta (desactivada por defecto: `ads.enabled`). Solo imágenes aprobadas
 * por moderación, siempre etiquetadas como "Publicidad", con conteo de impresiones y clics.
 */
class AdService
{
    public const SLOTS = ['home_banner' => 'Banner en portada', 'search_inline' => 'Entre resultados de búsqueda', 'listing_sidebar' => 'Lateral de una publicación'];

    /** @return array<string, mixed>|null */
    public function forSlot(string $slot): ?array
    {
        if (! service('settings')->bool('ads.enabled', false)) {
            return null;
        }

        $now = now_db();
        $ads = db_connect()->table('ads a')->select('a.*, m.uuid AS image_uuid')
            ->join('media_assets m', "m.id = a.image_media_id AND m.deleted_at IS NULL AND m.moderation_status IN ('safe','suspicious')")
            ->where('a.slot', $slot)->where('a.status', 'active')
            ->groupStart()->where('a.starts_at', null)->orWhere('a.starts_at <=', $now)->groupEnd()
            ->groupStart()->where('a.ends_at', null)->orWhere('a.ends_at >=', $now)->groupEnd()
            ->get()->getResultArray();

        if ($ads === []) {
            return null;
        }

        $ad = $ads[array_rand($ads)];
        db_connect()->table('ads')->where('id', $ad['id'])->set('impressions', 'impressions + 1', false)->update();

        return $ad;
    }

    /** Registra el clic y devuelve la URL de destino (solo http/https), o null. */
    public function click(int $adId): ?string
    {
        $ad = model(AdModel::class)->find($adId);
        if ($ad === null || $ad['status'] !== 'active' || ! preg_match('#^https?://#i', (string) $ad['target_url'])) {
            return null;
        }

        db_connect()->table('ads')->where('id', $adId)->set('clicks', 'clicks + 1', false)->update();
        service('analytics')->track('ad_click', ['meta' => ['ad_id' => $adId]]);

        return (string) $ad['target_url'];
    }

    /** Finaliza campañas vencidas (comando programado). */
    public function endExpired(): int
    {
        db_connect()->table('ads')->where('status', 'active')->where('ends_at <', now_db())->update(['status' => 'ended']);

        return db_connect()->affectedRows();
    }
}
