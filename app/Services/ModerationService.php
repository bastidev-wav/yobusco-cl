<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Listing;
use App\Entities\MediaAsset;
use App\Models\ListingModel;
use App\Models\MediaAssetModel;
use App\Models\ModerationAppealModel;
use App\Models\ModerationQueueModel;

/**
 * Cola de moderación, decisiones humanas y apelaciones.
 *
 * Ninguna decisión automática es irreversible: rechazar/bloquear oculta contenido, se
 * registra en auditoría y el usuario puede apelar. Las apelaciones aceptadas restauran el
 * contenido (previa nueva verificación de reglas duras).
 */
class ModerationService
{
    /**
     * Encola un ítem para revisión (evita duplicados pendientes del mismo ítem).
     *
     * @param list<array<string, mixed>> $flags
     */
    public function enqueue(string $itemType, int $itemId, string $reason, string $source, string $severity, float $score, array $flags = []): int
    {
        $model    = model(ModerationQueueModel::class);
        $existing = $model->where(['item_type' => $itemType, 'item_id' => $itemId])->whereIn('status', ['pending', 'in_review', 'escalated'])->first();

        if ($existing !== null) {
            // Se actualiza con la información más reciente (y la mayor severidad).
            $order = ['low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4];
            $model->update($existing['id'], [
                'severity' => $order[$severity] > $order[$existing['severity']] ? $severity : $existing['severity'],
                'score'    => max($score, (float) $existing['score']),
                'flags'    => $flags,
                'reason'   => mb_substr($reason, 0, 120),
            ]);

            return (int) $existing['id'];
        }

        return (int) $model->insert([
            'item_type' => $itemType, 'item_id' => $itemId, 'reason' => mb_substr($reason, 0, 120),
            'source' => $source, 'severity' => $severity, 'score' => $score, 'flags' => $flags, 'status' => 'pending',
        ], true);
    }

    /**
     * @param array{status?: string, item_type?: string, severity?: string} $filters
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function queue(array $filters = [], int $limit = 30, int $offset = 0): array
    {
        $build = static function () use ($filters) {
            $b = db_connect()->table('moderation_queue q');
            foreach (['status', 'item_type', 'severity'] as $col) {
                if (! empty($filters[$col])) {
                    $b->where('q.' . $col, $filters[$col]);
                }
            }

            return $b;
        };

        $total = $build()->countAllResults();
        $rows  = $build()->select('q.*')->orderBy("FIELD(q.severity,'critical','high','medium','low')", '', false)->orderBy('q.created_at', 'ASC')
            ->limit($limit, $offset)->get()->getResultArray();

        foreach ($rows as &$row) {
            $row['flags'] = json_decode((string) $row['flags'], true) ?: [];
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /** @return array<string, int> */
    public function stats(): array
    {
        $rows = db_connect()->table('moderation_queue')->select('status, COUNT(*) AS total')->groupBy('status')->get()->getResultArray();
        $out  = array_map('intval', array_column($rows, 'total', 'status'));

        $out['appeals_pending'] = db_connect()->table('moderation_appeals')->where('status', 'pending')->countAllResults();
        $out['reports_open']    = db_connect()->table('reports')->whereIn('status', ['open', 'reviewing'])->countAllResults();

        return $out;
    }

    // ------------------------------------------------------------------
    // Decisiones sobre publicaciones
    // ------------------------------------------------------------------

    public function decideListing(int $queueId, bool $approve, int $moderatorId, ?string $note = null): bool
    {
        $item = model(ModerationQueueModel::class)->find($queueId);
        if ($item === null || $item['item_type'] !== 'listing' || ! in_array($item['status'], ['pending', 'in_review', 'escalated'], true)) {
            return false;
        }

        /** @var Listing|null $listing */
        $listing = model(ListingModel::class)->find((int) $item['item_id']);
        if ($listing === null) {
            $this->close($queueId, 'rejected', $moderatorId, 'La publicación ya no existe.');

            return false;
        }

        if ($approve) {
            service('listings')->approve($listing, $moderatorId);
        } else {
            service('listings')->reject($listing, $note ?: 'No cumple nuestras políticas de publicación.', $moderatorId);
        }

        $this->close($queueId, $approve ? 'approved' : 'rejected', $moderatorId, $note);
        service('audit')->log('moderation_listing_' . ($approve ? 'approved' : 'rejected'), 'listing', $listing->id, [], ['note' => $note], ['queue_id' => $queueId], $moderatorId);

        return true;
    }

    // ------------------------------------------------------------------
    // Decisiones sobre imágenes
    // ------------------------------------------------------------------

    public function decideMedia(int $queueId, bool $approve, int $moderatorId, ?string $note = null, bool $blockHash = false): bool
    {
        $item = model(ModerationQueueModel::class)->find($queueId);
        if ($item === null || $item['item_type'] !== 'media' || ! in_array($item['status'], ['pending', 'in_review', 'escalated'], true)) {
            return false;
        }

        /** @var MediaAsset|null $asset */
        $asset = model(MediaAssetModel::class)->find((int) $item['item_id']);
        if ($asset === null) {
            $this->close($queueId, 'rejected', $moderatorId, 'La imagen ya no existe.');

            return false;
        }

        model(MediaAssetModel::class)->update($asset->id, [
            'moderation_status' => $approve ? 'safe' : 'blocked', 'moderated_by' => $moderatorId, 'moderated_at' => now_db(),
        ]);

        if (! $approve) {
            if ($blockHash) {
                service('imageModeration')->blockHash($asset, $note ?: 'Bloqueada por moderación', $moderatorId);
            }
            // Se retira de las publicaciones que la usan; el usuario puede apelar.
            db_connect()->table('listing_images')->where('media_asset_id', $asset->id)->delete();
            service('notifications')->notify($asset->owner_user_id, 'security', [
                'title' => 'Una imagen fue rechazada',
                'body'  => $note ?: 'La imagen no cumple nuestras políticas de moderación. Puedes apelar si crees que es un error.',
                'url'   => site_url('cuenta/moderacion'),
            ], false);
        } else {
            $this->reevaluateListingsWithMedia($asset->id);
        }

        $this->close($queueId, $approve ? 'approved' : 'rejected', $moderatorId, $note);
        service('audit')->log('moderation_media_' . ($approve ? 'approved' : 'blocked'), 'media', $asset->id, [], ['note' => $note, 'block_hash' => $blockHash], ['queue_id' => $queueId], $moderatorId);

        return true;
    }

    /** Si una publicación esperaba solo esta imagen, se publica automáticamente. */
    private function reevaluateListingsWithMedia(int $mediaId): void
    {
        $ids = array_column(db_connect()->table('listing_images')->select('listing_id')->where('media_asset_id', $mediaId)->get()->getResultArray(), 'listing_id');

        foreach ($ids as $listingId) {
            $listing = model(ListingModel::class)->find((int) $listingId);
            if ($listing !== null && $listing->status === 'pending' && $listing->moderation_status !== 'flagged') {
                service('listings')->tryAutoPublish($listing);
            }
        }
    }

    public function decide(int $queueId, string $status, int $moderatorId, ?string $note = null): void
    {
        $this->close($queueId, $status, $moderatorId, $note);
    }

    public function assign(int $queueId, int $moderatorId): void
    {
        model(ModerationQueueModel::class)->update($queueId, ['assigned_to' => $moderatorId, 'status' => 'in_review']);
    }

    // ------------------------------------------------------------------
    // Apelaciones
    // ------------------------------------------------------------------

    /**
     * @return array{ok: bool, error?: string, id?: int}
     */
    public function submitAppeal(int $userId, string $itemType, int $itemId, string $message): array
    {
        $message = trim(strip_tags($message));
        if (mb_strlen($message) < 20) {
            return ['ok' => false, 'error' => 'Explica con al menos 20 caracteres por qué crees que la decisión es un error.'];
        }

        if (! $this->userOwnsItem($userId, $itemType, $itemId)) {
            return ['ok' => false, 'error' => 'No puedes apelar este contenido.'];
        }

        $model = model(ModerationAppealModel::class);
        if ($model->where(['user_id' => $userId, 'item_type' => $itemType, 'item_id' => $itemId, 'status' => 'pending'])->countAllResults() > 0) {
            return ['ok' => false, 'error' => 'Ya enviaste una apelación para este contenido; la estamos revisando.'];
        }

        $id = (int) $model->insert([
            'user_id' => $userId, 'item_type' => $itemType, 'item_id' => $itemId,
            'message' => mb_substr($message, 0, 2000), 'status' => 'pending',
        ], true);

        $this->enqueue('listing' === $itemType ? 'listing' : 'media', $itemId, 'Apelación del usuario', 'appeal', 'medium', 0, []);
        service('audit')->log('appeal_submitted', $itemType, $itemId, [], [], ['appeal_id' => $id], $userId);

        return ['ok' => true, 'id' => $id];
    }

    public function decideAppeal(int $appealId, bool $accept, int $adminId, string $response): bool
    {
        $model  = model(ModerationAppealModel::class);
        $appeal = $model->find($appealId);
        if ($appeal === null || $appeal['status'] !== 'pending') {
            return false;
        }

        $model->update($appealId, [
            'status' => $accept ? 'accepted' : 'rejected', 'response' => mb_substr($response, 0, 2000),
            'decided_by' => $adminId, 'decided_at' => now_db(),
        ]);

        if ($accept) {
            if ($appeal['item_type'] === 'listing') {
                $listing = model(ListingModel::class)->find((int) $appeal['item_id']);
                if ($listing !== null) {
                    service('listings')->approve($listing, $adminId);
                }
            } elseif ($appeal['item_type'] === 'media') {
                model(MediaAssetModel::class)->update((int) $appeal['item_id'], ['moderation_status' => 'safe', 'moderated_by' => $adminId, 'moderated_at' => now_db()]);
            }
        }

        // Cierra elementos pendientes de la cola asociados.
        model(ModerationQueueModel::class)->where(['item_type' => $appeal['item_type'] === 'user' ? 'user' : $appeal['item_type'], 'item_id' => $appeal['item_id']])
            ->whereIn('status', ['pending', 'in_review', 'escalated'])
            ->set(['status' => $accept ? 'approved' : 'rejected', 'decided_by' => $adminId, 'decided_at' => now_db(), 'decision_note' => 'Apelación ' . ($accept ? 'aceptada' : 'rechazada')])->update();

        service('notifications')->notify((int) $appeal['user_id'], 'security', [
            'title' => $accept ? 'Tu apelación fue aceptada' : 'Tu apelación fue rechazada',
            'body'  => $response,
            'url'   => site_url('cuenta/moderacion'),
        ], false);
        service('audit')->log('appeal_' . ($accept ? 'accepted' : 'rejected'), $appeal['item_type'], (int) $appeal['item_id'], [], ['response' => $response], ['appeal_id' => $appealId], $adminId);

        return true;
    }

    /**
     * Contenido del usuario que está oculto/rechazado y que podría apelar.
     *
     * @return array{listings: list<array<string, mixed>>, media: list<array<string, mixed>>, appeals: list<array<string, mixed>>}
     */
    public function userModerationOverview(int $userId): array
    {
        $db = db_connect();

        return [
            'listings' => $db->table('listings')->select('id, title, status, rejection_reason, updated_at')->where('user_id', $userId)
                ->whereIn('status', ['rejected', 'pending'])->where('deleted_at', null)->orderBy('updated_at', 'DESC')->limit(30)->get()->getResultArray(),
            'media'    => $db->table('media_assets')->select('id, uuid, original_name, moderation_status, moderated_at')->where('owner_user_id', $userId)
                ->whereIn('moderation_status', ['blocked', 'manual_review'])->where('deleted_at', null)->orderBy('id', 'DESC')->limit(30)->get()->getResultArray(),
            'appeals'  => $db->table('moderation_appeals')->where('user_id', $userId)->orderBy('id', 'DESC')->limit(30)->get()->getResultArray(),
        ];
    }

    // ------------------------------------------------------------------

    private function close(int $queueId, string $status, int $moderatorId, ?string $note): void
    {
        model(ModerationQueueModel::class)->update($queueId, [
            'status' => $status, 'decided_by' => $moderatorId, 'decided_at' => now_db(), 'decision_note' => $note,
        ]);
    }

    private function userOwnsItem(int $userId, string $itemType, int $itemId): bool
    {
        $db = db_connect();

        return match ($itemType) {
            'listing' => $db->table('listings')->where(['id' => $itemId, 'user_id' => $userId])->countAllResults() > 0,
            'media'   => $db->table('media_assets')->where(['id' => $itemId, 'owner_user_id' => $userId])->countAllResults() > 0,
            default   => false,
        };
    }
}
