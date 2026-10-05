<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Deal;
use App\Entities\Review;
use App\Libraries\Identity;
use App\Models\DealModel;
use App\Models\ReviewModel;

/**
 * Reputación. Solo se puede calificar tras una operación (Deal) real y completada, solo la
 * contraparte, una vez por operación. No existe forma de calificarse a uno mismo.
 */
class ReviewService
{
    public const CRITERIA = [
        'communication' => 'Comunicación', 'compliance' => 'Cumplimiento', 'quality' => 'Calidad', 'price' => 'Precio', 'experience' => 'Experiencia',
    ];

    /**
     * @return array{ok: bool, error?: string, deal?: Deal}
     */
    public function canReview(int $userId, int $dealId): array
    {
        $deal = model(DealModel::class)->find($dealId);

        if ($deal === null || ! $deal->hasParticipant($userId)) {
            return ['ok' => false, 'error' => 'No encontramos esa operación.'];
        }
        if ($deal->seller_id === $deal->buyer_id) {
            return ['ok' => false, 'error' => 'No puedes calificarte a ti mismo.'];
        }
        if ($deal->status !== 'completed') {
            return ['ok' => false, 'error' => 'Podrás calificar cuando la operación esté completada.'];
        }
        if (model(ReviewModel::class)->where(['deal_id' => $dealId, 'reviewer_id' => $userId])->countAllResults() > 0) {
            return ['ok' => false, 'error' => 'Ya calificaste esta operación.'];
        }

        return ['ok' => true, 'deal' => $deal];
    }

    /**
     * @param array<string, mixed> $input rating (1-5) y opcionales communication, compliance, quality, price, experience, comment
     *
     * @return array{ok: bool, errors: array<string, string>, review?: Review}
     */
    public function create(int $userId, int $dealId, array $input): array
    {
        $check = $this->canReview($userId, $dealId);
        if (! $check['ok']) {
            return ['ok' => false, 'errors' => ['_' => $check['error']]];
        }

        $deal   = $check['deal'];
        $errors = [];

        // Límite diario para frenar reseñas masivas.
        $today = model(ReviewModel::class)->where('reviewer_id', $userId)->where('created_at >=', date('Y-m-d 00:00:00'))->countAllResults();
        if ($today >= 10) {
            return ['ok' => false, 'errors' => ['_' => 'Alcanzaste el límite diario de reseñas.']];
        }

        $rating = (int) ($input['rating'] ?? 0);
        if ($rating < 1 || $rating > 5) {
            $errors['rating'] = 'Selecciona de 1 a 5 estrellas.';
        }

        $subs = [];
        foreach (array_keys(self::CRITERIA) as $key) {
            $value = $input[$key] ?? null;
            if ($value === null || $value === '') {
                $subs[$key] = null;
            } elseif (! ctype_digit((string) $value) || (int) $value < 1 || (int) $value > 5) {
                $errors[$key] = 'La calificación debe ser de 1 a 5.';
            } else {
                $subs[$key] = (int) $value;
            }
        }

        $comment = trim(strip_tags((string) ($input['comment'] ?? '')));
        if (mb_strlen($comment) > 1500) {
            $errors['comment'] = 'El comentario es demasiado largo (máximo 1500 caracteres).';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        // Moderación del comentario.
        $status = 'published';
        if ($comment !== '') {
            $analysis = service('textModeration')->analyze($comment, ['public' => true]);
            if ($analysis['decision'] === 'reject') {
                return ['ok' => false, 'errors' => ['comment' => 'Tu comentario contiene lenguaje que no cumple nuestras políticas. Edítalo e inténtalo de nuevo.']];
            }
            if ($analysis['decision'] === 'review') {
                $status = 'pending';
            }
            $comment = service('textModeration')->maskPii($comment);
        }

        $revieweeId = $deal->counterpartOf($userId);
        $id         = model(ReviewModel::class)->insert([
            'deal_id' => $deal->id, 'listing_id' => $deal->listing_id, 'reviewer_id' => $userId, 'reviewee_id' => $revieweeId,
            'rating' => $rating, 'comment' => $comment !== '' ? $comment : null, 'status' => $status,
        ] + $subs, true);

        if ($status === 'pending') {
            service('moderation')->enqueue('review', (int) $id, 'Reseña en revisión', 'auto_text', 'low', 30, []);
        }

        $this->recompute($revieweeId);
        service('audit')->log('review_created', 'review', (int) $id, [], ['rating' => $rating], [], $userId);
        service('notifications')->notify($revieweeId, 'review', [
            'title' => 'Recibiste una nueva reseña', 'body' => str_repeat('★', $rating) . str_repeat('☆', 5 - $rating) . ($comment !== '' ? ' · ' . mb_substr($comment, 0, 100) : ''),
            'url' => site_url('cuenta/resenas'),
        ], false);

        return ['ok' => true, 'errors' => [], 'review' => model(ReviewModel::class)->find($id)];
    }

    public function reply(int $reviewId, int $userId, string $text): bool
    {
        $review = model(ReviewModel::class)->find($reviewId);
        $text   = trim(strip_tags($text));

        if ($review === null || $review->reviewee_id !== $userId || $text === '' || mb_strlen($text) > 800 || ! empty($review->reply)) {
            return false;
        }

        $analysis = service('textModeration')->analyze($text, ['public' => true]);
        if ($analysis['decision'] === 'reject') {
            return false;
        }

        model(ReviewModel::class)->update($reviewId, ['reply' => service('textModeration')->maskPii($text), 'replied_at' => now_db()]);

        return true;
    }

    /** Recalcula el promedio y la cantidad de reseñas publicadas del usuario. */
    public function recompute(int $userId): void
    {
        $row = db_connect()->table('reviews')->select('AVG(rating) AS avg_rating, COUNT(*) AS total')
            ->where(['reviewee_id' => $userId, 'status' => 'published'])->get()->getRowArray();

        db_connect()->table('user_profiles')->where('user_id', $userId)->update([
            'rating_avg' => round((float) ($row['avg_rating'] ?? 0), 2), 'rating_count' => (int) ($row['total'] ?? 0), 'updated_at' => now_db(),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forUser(int $userId, int $limit = 20, int $offset = 0): array
    {
        $rows = db_connect()->table('reviews r')
            ->select('r.*, u.first_name, u.last_name, p.display_name_mode, p.alias, l.title AS listing_title')
            ->join('users u', 'u.id = r.reviewer_id')->join('user_profiles p', 'p.user_id = u.id', 'left')->join('listings l', 'l.id = r.listing_id', 'left')
            ->where(['r.reviewee_id' => $userId, 'r.status' => 'published'])->orderBy('r.id', 'DESC')->limit($limit, $offset)->get()->getResultArray();

        foreach ($rows as &$row) {
            $row['reviewer_name'] = Identity::displayName($row['first_name'], $row['last_name'], $row['display_name_mode'] ?? 'full', $row['alias'] ?? null);
        }

        return $rows;
    }

    /**
     * @return array{avg: float, count: int, histogram: array<int, int>, criteria: array<string, float|null>}
     */
    public function summary(int $userId): array
    {
        $db   = db_connect();
        $base = ['reviewee_id' => $userId, 'status' => 'published'];

        $row = $db->table('reviews')->select('AVG(rating) AS avg_rating, COUNT(*) AS total, AVG(communication) AS c1, AVG(compliance) AS c2, AVG(quality) AS c3, AVG(price) AS c4, AVG(experience) AS c5')
            ->where($base)->get()->getRowArray();

        $histogram = array_fill_keys([5, 4, 3, 2, 1], 0);
        foreach ($db->table('reviews')->select('rating, COUNT(*) AS total')->where($base)->groupBy('rating')->get()->getResultArray() as $h) {
            $histogram[(int) $h['rating']] = (int) $h['total'];
        }

        return [
            'avg' => round((float) ($row['avg_rating'] ?? 0), 2), 'count' => (int) ($row['total'] ?? 0), 'histogram' => $histogram,
            'criteria' => [
                'communication' => isset($row['c1']) ? round((float) $row['c1'], 1) : null, 'compliance' => isset($row['c2']) ? round((float) $row['c2'], 1) : null,
                'quality' => isset($row['c3']) ? round((float) $row['c3'], 1) : null, 'price' => isset($row['c4']) ? round((float) $row['c4'], 1) : null,
                'experience' => isset($row['c5']) ? round((float) $row['c5'], 1) : null,
            ],
        ];
    }

    /** Oculta/publica una reseña (moderación). */
    public function setStatus(int $reviewId, string $status, int $moderatorId): bool
    {
        if (! in_array($status, ['published', 'hidden', 'pending'], true)) {
            return false;
        }

        $review = model(ReviewModel::class)->find($reviewId);
        if ($review === null) {
            return false;
        }

        model(ReviewModel::class)->update($reviewId, ['status' => $status]);
        $this->recompute($review->reviewee_id);
        service('audit')->log('review_' . $status, 'review', $reviewId, [], [], [], $moderatorId);

        return true;
    }
}
