<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\User;
use App\Models\ListingModel;
use App\Models\ReportModel;

/**
 * Reportes de usuarios sobre publicaciones, perfiles, mensajes, reseñas e imágenes.
 * Varios reportes distintos sobre una publicación la pausan y la envían a revisión.
 */
class ReportService
{
    public const REASONS = [
        'spam' => 'Spam o publicidad engañosa', 'scam' => 'Posible estafa o fraude', 'prohibited' => 'Artículo o servicio prohibido',
        'offensive' => 'Contenido ofensivo o abusivo', 'duplicate' => 'Publicación duplicada', 'wrong_category' => 'Categoría o precio incorrectos',
        'sexual' => 'Contenido sexual', 'violence' => 'Violencia', 'other' => 'Otro motivo',
    ];

    public const TARGETS = ['listing', 'user', 'message', 'review', 'media', 'conversation'];

    /**
     * @return array{ok: bool, error?: string, id?: int}
     */
    public function create(User $reporter, string $targetType, int $targetId, string $reason, ?string $details = null): array
    {
        if (! in_array($targetType, self::TARGETS, true) || ! isset(self::REASONS[$reason])) {
            return ['ok' => false, 'error' => 'Reporte no válido.'];
        }

        $ownerId = $this->ownerOf($targetType, $targetId);
        if ($ownerId === null) {
            return ['ok' => false, 'error' => 'No encontramos el contenido que quieres reportar.'];
        }
        if ($ownerId === $reporter->id) {
            return ['ok' => false, 'error' => 'No puedes reportar tu propio contenido.'];
        }

        $model = model(ReportModel::class);
        if ($model->where(['reporter_id' => $reporter->id, 'target_type' => $targetType, 'target_id' => $targetId])->whereIn('status', ['open', 'reviewing'])->countAllResults() > 0) {
            return ['ok' => false, 'error' => 'Ya reportaste este contenido; lo estamos revisando.'];
        }

        $today = $model->where('reporter_id', $reporter->id)->where('created_at >=', date('Y-m-d 00:00:00'))->countAllResults();
        if ($today >= 20) {
            return ['ok' => false, 'error' => 'Alcanzaste el límite diario de reportes.'];
        }

        $id = (int) $model->insert([
            'reporter_id' => $reporter->id, 'target_type' => $targetType, 'target_id' => $targetId, 'reason' => $reason,
            'details' => $details ? mb_substr(trim(strip_tags($details)), 0, 1500) : null, 'status' => 'open',
        ], true);

        service('analytics')->track('report', ['user_id' => $reporter->id, 'listing_id' => $targetType === 'listing' ? $targetId : null, 'meta' => ['reason' => $reason, 'target' => $targetType]]);
        service('audit')->log('report_created', $targetType, $targetId, [], ['reason' => $reason], ['report_id' => $id], $reporter->id);

        if ($targetType === 'listing') {
            $this->escalateListing($targetId, $reason);
        } else {
            service('moderation')->enqueue($targetType === 'media' ? 'media' : ($targetType === 'user' ? 'user' : ($targetType === 'review' ? 'review' : 'message')), $targetId, 'Reporte: ' . self::REASONS[$reason], 'report', 'medium', 0, []);
        }

        return ['ok' => true, 'id' => $id];
    }

    /**
     * Resuelve un reporte (personal de moderación).
     */
    public function resolve(int $reportId, string $status, int $moderatorId, ?string $note = null, bool $takeAction = false): bool
    {
        if (! in_array($status, ['resolved', 'dismissed', 'reviewing'], true)) {
            return false;
        }

        $report = model(ReportModel::class)->find($reportId);
        if ($report === null) {
            return false;
        }

        model(ReportModel::class)->update($reportId, [
            'status' => $status, 'resolved_by' => in_array($status, ['resolved', 'dismissed'], true) ? $moderatorId : null,
            'resolution_note' => $note ? mb_substr(trim(strip_tags($note)), 0, 1000) : null,
            'resolved_at' => in_array($status, ['resolved', 'dismissed'], true) ? now_db() : null,
        ]);

        if ($status === 'resolved' && $takeAction && $report['target_type'] === 'listing') {
            $listing = service('listings')->find((int) $report['target_id']);
            if ($listing !== null) {
                service('listings')->reject($listing, $note ?: 'Retirada tras un reporte verificado por moderación.', $moderatorId);
            }
        }

        if ($status === 'dismissed' && $report['target_type'] === 'listing') {
            // Si ya no quedan reportes abiertos y estaba pausada por reportes, se reactiva.
            $open = model(ReportModel::class)->where(['target_type' => 'listing', 'target_id' => $report['target_id']])->whereIn('status', ['open', 'reviewing'])->countAllResults();
            $listing = service('listings')->find((int) $report['target_id']);
            if ($open === 0 && $listing !== null && $listing->status === 'pending' && $listing->moderation_status === 'flagged' && str_contains((string) json_encode($listing->moderation_flags ?? []), 'reports_threshold')) {
                service('listings')->approve($listing, $moderatorId);
            }
        }

        if (in_array($status, ['resolved', 'dismissed'], true)) {
            service('notifications')->notify((int) $report['reporter_id'], 'report_result', [
                'title' => 'Revisamos tu reporte', 'body' => $status === 'resolved' ? 'Tomamos medidas sobre el contenido reportado. ¡Gracias por ayudar!' : 'Revisamos el contenido y no encontramos una infracción.',
                'url' => site_url('cuenta'),
            ], false);
        }

        service('audit')->log('report_' . $status, 'report', $reportId, [], ['note' => $note, 'action' => $takeAction], [], $moderatorId);

        return true;
    }

    /** @return array<string, int> */
    public function openCounts(): array
    {
        $rows = db_connect()->table('reports')->select('target_type, COUNT(*) AS total')->whereIn('status', ['open', 'reviewing'])->groupBy('target_type')->get()->getResultArray();

        return array_map('intval', array_column($rows, 'total', 'target_type'));
    }

    // ------------------------------------------------------------------

    private function escalateListing(int $listingId, string $reason): void
    {
        db_connect()->table('listings')->where('id', $listingId)->set('reports_count', 'reports_count + 1', false)->update();

        $distinct = model(ReportModel::class)->select('COUNT(DISTINCT reporter_id) AS total')->where(['target_type' => 'listing', 'target_id' => $listingId])
            ->whereIn('status', ['open', 'reviewing'])->first()['total'] ?? 0;

        $severity = in_array($reason, ['scam', 'sexual', 'violence', 'prohibited'], true) ? 'high' : 'medium';

        service('moderation')->enqueue('listing', $listingId, 'Reportada por usuarios (' . $distinct . ')', 'report', $severity, 0, []);

        if ((int) $distinct >= platform()->reportsAutoHideThreshold) {
            $listing = service('listings')->find($listingId);
            if ($listing !== null && $listing->isPublished()) {
                model(ListingModel::class)->update($listingId, [
                    'status' => 'pending', 'moderation_status' => 'flagged',
                    'moderation_flags' => array_merge($listing->moderation_flags ?? [], [['code' => 'reports_threshold', 'label' => 'Reportada por varios usuarios', 'weight' => 0]]),
                ]);
                service('queue')->dispatch(\App\Jobs\IndexListingJob::class, ['listing_id' => $listingId], 'search');
                service('notifications')->notify($listing->user_id, 'security', [
                    'title' => 'Tu publicación está en revisión', 'body' => 'Recibió varios reportes y la revisaremos antes de volver a mostrarla.', 'url' => site_url('cuenta/moderacion'),
                ], false);
            }
        }
    }

    private function ownerOf(string $type, int $id): ?int
    {
        $db = db_connect();

        return match ($type) {
            'listing'      => ($r = $db->table('listings')->select('user_id')->where('id', $id)->get()->getRowArray()) ? (int) $r['user_id'] : null,
            'user'         => ($r = $db->table('users')->select('id')->where('id', $id)->get()->getRowArray()) ? (int) $r['id'] : null,
            'message'      => ($r = $db->table('messages')->select('sender_id')->where('id', $id)->get()->getRowArray()) ? (int) $r['sender_id'] : null,
            'review'       => ($r = $db->table('reviews')->select('reviewer_id')->where('id', $id)->get()->getRowArray()) ? (int) $r['reviewer_id'] : null,
            'media'        => ($r = $db->table('media_assets')->select('owner_user_id')->where('id', $id)->get()->getRowArray()) ? (int) $r['owner_user_id'] : null,
            'conversation' => ($r = $db->table('conversations')->select('initiator_id')->where('id', $id)->get()->getRowArray()) ? 0 : null,
            default        => null,
        };
    }
}
