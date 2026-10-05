<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Deal;
use App\Entities\Listing;
use App\Entities\Quote;
use App\Models\DealModel;

/**
 * Operaciones entre usuarios (cotización aceptada, venta o arriendo concretado).
 * Solo existiendo una operación se puede dejar una reseña, lo que evita reseñas falsas
 * y autocalificaciones.
 */
class DealService
{
    public function openForQuote(Quote $quote, Listing $request, int $requesterId): Deal
    {
        $existing = model(DealModel::class)->where('quote_id', $quote->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $id = model(DealModel::class)->insert([
            'listing_id' => $request->id, 'quote_id' => $quote->id, 'seller_id' => $quote->professional_id, 'buyer_id' => $requesterId,
            'amount' => $quote->price, 'currency' => $quote->currency, 'status' => 'open',
        ], true);

        return model(DealModel::class)->find($id);
    }

    /**
     * Operación por venta/arriendo de una publicación con una contraparte.
     */
    public function openForListing(Listing $listing, int $sellerId, int $buyerId, bool $completed = true): ?Deal
    {
        if ($sellerId === $buyerId) {
            return null;
        }

        $existing = model(DealModel::class)->where(['listing_id' => $listing->id, 'seller_id' => $sellerId, 'buyer_id' => $buyerId])->first();
        if ($existing !== null) {
            return $existing;
        }

        $id = model(DealModel::class)->insert([
            'listing_id' => $listing->id, 'seller_id' => $sellerId, 'buyer_id' => $buyerId,
            'amount' => $listing->price, 'currency' => $listing->currency,
            'status' => $completed ? 'completed' : 'open', 'completed_at' => $completed ? now_db() : null,
        ], true);

        service('notifications')->notify($buyerId, 'review', [
            'title' => 'Cuéntanos cómo te fue', 'body' => 'Califica tu experiencia con «' . $listing->title . '».', 'url' => site_url('cuenta/operaciones'),
        ], false);

        return model(DealModel::class)->find($id);
    }

    public function complete(int $dealId, int $userId): bool
    {
        $deal = model(DealModel::class)->find($dealId);
        if ($deal === null || ! $deal->hasParticipant($userId) || $deal->status === 'completed') {
            return false;
        }

        model(DealModel::class)->update($dealId, ['status' => 'completed', 'completed_at' => now_db()]);
        $counterpart = $deal->counterpartOf($userId);
        service('notifications')->notify($counterpart, 'review', [
            'title' => 'Operación completada', 'body' => 'Ya puedes calificar a la otra parte.', 'url' => site_url('cuenta/operaciones'),
        ], false);

        // Suma de operaciones completadas en el perfil de ambos.
        foreach ([$deal->seller_id, $deal->buyer_id] as $uid) {
            db_connect()->table('user_profiles')->where('user_id', $uid)->set('deals_completed', 'deals_completed + 1', false)->update();
        }

        return true;
    }

    /**
     * Operaciones de un usuario con datos de la contraparte y estado de reseñas.
     *
     * @return list<array<string, mixed>>
     */
    public function forUser(int $userId): array
    {
        return db_connect()->query(
            'SELECT d.*, l.title AS listing_title, l.slug AS listing_slug, '
            . 'IF(d.seller_id = ?, d.buyer_id, d.seller_id) AS counterpart_id, '
            . "(SELECT CONCAT(u.first_name, ' ', LEFT(u.last_name, 1), '.') FROM users u WHERE u.id = IF(d.seller_id = ?, d.buyer_id, d.seller_id)) AS counterpart_name, "
            . '(SELECT COUNT(*) FROM reviews r WHERE r.deal_id = d.id AND r.reviewer_id = ?) AS reviewed_by_me '
            . 'FROM deals d LEFT JOIN listings l ON l.id = d.listing_id '
            . 'WHERE (d.seller_id = ? OR d.buyer_id = ?) AND d.status <> ? ORDER BY d.id DESC LIMIT 100',
            [$userId, $userId, $userId, $userId, $userId, 'cancelled'],
        )->getResultArray();
    }

    public function find(int $id): ?Deal
    {
        return model(DealModel::class)->find($id);
    }
}
