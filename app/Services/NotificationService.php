<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\NotificationModel;
use Throwable;

/**
 * Notificaciones internas (campana) + correo opcional según las preferencias del usuario.
 *
 * Tipos: new_message, new_quote, quote_accepted, new_match, listing_approved, listing_rejected,
 *        listing_expired, new_lead, payment, renewal, security, verification, review, report_result.
 */
class NotificationService
{
    /** Tipo de notificación => [columna de preferencia de email | null (siempre), plantilla]. */
    private const EMAIL_RULES = [
        'new_message'  => ['notify_email_messages', 'new_message'],
        'new_quote'    => ['notify_email_quotes', 'new_quote'],
        'new_match'    => ['notify_email_matches', 'new_match'],
        'new_lead'     => ['notify_email_matches', 'new_match'],
        'payment'      => [null, 'payment_receipt'],
        'renewal'      => [null, 'renewal'],
        'security'     => [null, 'security_alert'],
    ];

    /**
     * @param array{title: string, body?: string|null, url?: string|null, data?: array<string, mixed>} $payload
     */
    public function notify(int $userId, string $type, array $payload, bool $allowEmail = true): void
    {
        try {
            $title = mb_substr($payload['title'], 0, 160);
            $body  = isset($payload['body']) ? mb_substr((string) $payload['body'], 0, 500) : null;

            model(NotificationModel::class)->insert([
                'user_id' => $userId, 'type' => $type, 'title' => $title, 'body' => $body,
                'url' => $payload['url'] ?? null, 'data' => $payload['data'] ?? null,
            ]);

            if ($allowEmail) {
                $this->maybeEmail($userId, $type, $title, $body, $payload['url'] ?? null, $payload['data'] ?? []);
            }
        } catch (Throwable $e) {
            log_message('error', 'No se pudo crear la notificación [' . $type . ']: ' . $e->getMessage());
        }
    }

    public function unreadCount(int $userId): int
    {
        return model(NotificationModel::class)->where('user_id', $userId)->where('read_at', null)->countAllResults();
    }

    /**
     * @return list<\App\Entities\Notification>
     */
    public function latest(int $userId, int $limit = 20, int $offset = 0): array
    {
        return model(NotificationModel::class)->where('user_id', $userId)->orderBy('id', 'DESC')->findAll($limit, $offset);
    }

    public function markRead(int $userId, ?int $notificationId = null): void
    {
        $builder = model(NotificationModel::class)->where('user_id', $userId)->where('read_at', null);
        if ($notificationId !== null) {
            $builder->where('id', $notificationId);
        }

        $builder->set(['read_at' => now_db()])->update();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function maybeEmail(int $userId, string $type, string $title, ?string $body, ?string $url, array $data): void
    {
        $rule = self::EMAIL_RULES[$type] ?? null;
        if ($rule === null) {
            return;
        }

        [$prefColumn, $template] = $rule;
        $row = db_connect()->table('users u')->select('u.email, u.first_name, u.status, p.' . ($prefColumn ?? 'user_id') . ' AS pref')
            ->join('user_profiles p', 'p.user_id = u.id', 'left')->where('u.id', $userId)->get()->getRowArray();

        if ($row === null || $row['status'] !== 'active') {
            return;
        }

        if ($prefColumn !== null && empty($row['pref'])) {
            return;
        }

        service('mail')->send($row['email'], $template, [
            'name' => $row['first_name'], 'title' => $title, 'message' => $body, 'url' => $url ?: site_url('cuenta/notificaciones'),
        ] + $data, $title);
    }
}
