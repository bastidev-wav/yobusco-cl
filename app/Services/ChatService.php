<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Conversation;
use App\Entities\Listing;
use App\Entities\Message;
use App\Entities\User;
use App\Libraries\Geo;
use App\Libraries\Identity;
use App\Libraries\MoneyInput;
use App\Models\ConversationModel;
use App\Models\MessageModel;
use App\Models\UserBlockModel;

/**
 * Mensajería entre usuarios (conversaciones, mensajes, imágenes, archivos, ofertas, fechas,
 * ubicación, bloqueo y reportes). Inicialmente por polling AJAX (`messagesAfter`); la
 * estructura permite agregar WebSockets sin cambiar el modelo de datos.
 */
class ChatService
{
    public const TYPES = ['text', 'image', 'file', 'offer', 'date', 'location', 'quote', 'system'];

    // ------------------------------------------------------------------
    // Conversaciones
    // ------------------------------------------------------------------

    /**
     * Abre (o reutiliza) una conversación entre dos usuarios, opcionalmente sobre una publicación.
     *
     * @return array{ok: bool, error?: string, conversation?: Conversation, created?: bool}
     */
    public function start(User $initiator, int $recipientId, ?Listing $listing = null): array
    {
        if ($initiator->id === $recipientId) {
            return ['ok' => false, 'error' => 'No puedes enviarte mensajes a ti mismo.'];
        }

        $recipient = service('users')->find($recipientId);
        if ($recipient === null || ! $recipient->isActive()) {
            return ['ok' => false, 'error' => 'Este usuario no está disponible.'];
        }

        if ($this->isBlockedBetween($initiator->id, $recipientId)) {
            return ['ok' => false, 'error' => 'No puedes enviar mensajes a este usuario.'];
        }

        if ($listing !== null && $listing->user_id !== $recipientId) {
            return ['ok' => false, 'error' => 'La publicación no pertenece a ese usuario.'];
        }

        $model    = model(ConversationModel::class);
        $existing = $model->where('listing_id', $listing?->id)->groupStart()
            ->groupStart()->where('initiator_id', $initiator->id)->where('recipient_id', $recipientId)->groupEnd()
            ->orGroupStart()->where('initiator_id', $recipientId)->where('recipient_id', $initiator->id)->groupEnd()
            ->groupEnd()->first();

        if ($listing === null) {
            $existing = $model->where('listing_id', null)->groupStart()
                ->groupStart()->where('initiator_id', $initiator->id)->where('recipient_id', $recipientId)->groupEnd()
                ->orGroupStart()->where('initiator_id', $recipientId)->where('recipient_id', $initiator->id)->groupEnd()
                ->groupEnd()->first();
        }

        if ($existing !== null) {
            return ['ok' => true, 'conversation' => $existing, 'created' => false];
        }

        // Freno de spam: cuentas nuevas no pueden abrir cientos de conversaciones.
        $today = $model->where('initiator_id', $initiator->id)->where('created_at >=', date('Y-m-d 00:00:00'))->countAllResults();
        $limit = (time() - strtotime((string) $initiator->created_at)) < 86400 * platform()->newAccountDays ? 15 : 60;
        if ($today >= $limit) {
            return ['ok' => false, 'error' => 'Alcanzaste el límite diario de conversaciones nuevas. Intenta mañana.'];
        }

        $id = $model->insert([
            'listing_id' => $listing?->id, 'initiator_id' => $initiator->id, 'recipient_id' => $recipientId, 'status' => 'open',
            'initiator_unread' => 0, 'recipient_unread' => 0, 'initiator_archived' => 0, 'recipient_archived' => 0,
        ], true);

        if ($listing !== null) {
            service('listings')->recordContact($listing);
            service('analytics')->track('contact_user', ['user_id' => $initiator->id, 'listing_id' => $listing->id, 'category_id' => $listing->category_id, 'commune_id' => $listing->commune_id]);
        } else {
            service('analytics')->track('contact_user', ['user_id' => $initiator->id]);
        }

        return ['ok' => true, 'conversation' => $model->find($id), 'created' => true];
    }

    public function find(int $id, int $userId): ?Conversation
    {
        $conversation = model(ConversationModel::class)->find($id);

        return $conversation !== null && $conversation->hasParticipant($userId) ? $conversation : null;
    }

    /**
     * Lista de conversaciones del usuario con datos de la contraparte (respetando su privacidad).
     *
     * @return list<array<string, mixed>>
     */
    public function listFor(int $userId, bool $archived = false): array
    {
        $rows = db_connect()->query(
            'SELECT c.*, IF(c.initiator_id = ?, c.recipient_id, c.initiator_id) AS other_id, '
            . 'l.title AS listing_title, l.slug AS listing_slug, l.type AS listing_type, '
            . 'u.first_name, u.last_name, u.uuid AS other_uuid, p.display_name_mode, p.alias, '
            . "(SELECT m.uuid FROM media_assets m WHERE m.id = p.avatar_media_id AND m.moderation_status IN ('safe','suspicious') AND m.deleted_at IS NULL) AS avatar_uuid "
            . 'FROM conversations c '
            . 'JOIN users u ON u.id = IF(c.initiator_id = ?, c.recipient_id, c.initiator_id) '
            . 'LEFT JOIN user_profiles p ON p.user_id = u.id '
            . 'LEFT JOIN listings l ON l.id = c.listing_id '
            . 'WHERE (c.initiator_id = ? AND c.initiator_archived = ?) OR (c.recipient_id = ? AND c.recipient_archived = ?) '
            . 'ORDER BY COALESCE(c.last_message_at, c.created_at) DESC LIMIT 200',
            [$userId, $userId, $userId, (int) $archived, $userId, (int) $archived],
        )->getResultArray();

        foreach ($rows as &$row) {
            $row['other_name'] = Identity::displayName($row['first_name'], $row['last_name'], $row['display_name_mode'] ?? 'full', $row['alias'] ?? null);
            $row['unread']     = (int) ($row['initiator_id'] === $userId ? $row['initiator_unread'] : $row['recipient_unread']);
        }

        return $rows;
    }

    public function unreadTotal(int $userId): int
    {
        $row = db_connect()->query(
            'SELECT COALESCE(SUM(IF(initiator_id = ?, initiator_unread, recipient_unread)), 0) AS total FROM conversations '
            . 'WHERE (initiator_id = ? AND initiator_archived = 0) OR (recipient_id = ? AND recipient_archived = 0)',
            [$userId, $userId, $userId],
        )->getRowArray();

        return (int) ($row['total'] ?? 0);
    }

    /** @return array<string, mixed> datos públicos de la contraparte */
    public function counterpart(Conversation $conversation, int $userId): array
    {
        return service('users')->publicProfile($conversation->otherParticipantId($userId)) ?? ['name' => 'Usuario', 'id' => $conversation->otherParticipantId($userId), 'badges' => []];
    }

    // ------------------------------------------------------------------
    // Mensajes
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $data body, media_asset_id, amount, currency, note, datetime, lat, lng, label, quote_id
     *
     * @return array{ok: bool, error?: string, message?: array<string, mixed>}
     */
    public function send(Conversation $conversation, User $sender, string $type, array $data = []): array
    {
        if (! $conversation->hasParticipant($sender->id)) {
            return ['ok' => false, 'error' => 'No participas en esta conversación.'];
        }
        if (! in_array($type, self::TYPES, true) || $type === 'system') {
            return ['ok' => false, 'error' => 'Tipo de mensaje no válido.'];
        }

        $recipientId = $conversation->otherParticipantId($sender->id);
        if ($this->isBlockedBetween($sender->id, $recipientId)) {
            return ['ok' => false, 'error' => 'No puedes enviar mensajes a este usuario.'];
        }

        $limit = platform()->chatMessagesPerMinute;
        if (! service('throttler')->check('chat_' . $sender->id, $limit, MINUTE)) {
            return ['ok' => false, 'error' => 'Estás enviando mensajes muy rápido. Espera unos segundos.'];
        }

        $body    = null;
        $payload = null;
        $mediaId = null;
        $flags   = null;

        switch ($type) {
            case 'text':
                $body = trim((string) ($data['body'] ?? ''));
                if ($body === '') {
                    return ['ok' => false, 'error' => 'Escribe un mensaje.'];
                }
                if (mb_strlen($body) > platform()->chatMaxBodyLength) {
                    return ['ok' => false, 'error' => 'El mensaje es demasiado largo.'];
                }
                $body = strip_tags($body);
                break;

            case 'image':
            case 'file':
                $mediaId = (int) ($data['media_asset_id'] ?? 0);
                $asset   = $mediaId > 0 ? model(\App\Models\MediaAssetModel::class)->where(['id' => $mediaId, 'owner_user_id' => $sender->id])->first() : null;
                if ($asset === null || ($type === 'image') !== ($asset->kind === 'image')) {
                    return ['ok' => false, 'error' => 'El archivo adjunto no es válido.'];
                }
                $body    = isset($data['body']) ? mb_substr(trim(strip_tags((string) $data['body'])), 0, 300) : null;
                $payload = ['name' => $asset->original_name];
                break;

            case 'offer':
                $amount = MoneyInput::parse($data['amount'] ?? null);
                if ($amount === null || $amount === false || $amount <= 0) {
                    return ['ok' => false, 'error' => 'Indica un monto válido para la oferta.'];
                }
                $currency = in_array($data['currency'] ?? 'CLP', ['CLP', 'UF', 'USD'], true) ? $data['currency'] ?? 'CLP' : 'CLP';
                $payload  = ['amount' => $amount, 'currency' => $currency, 'note' => mb_substr(trim(strip_tags((string) ($data['note'] ?? ''))), 0, 300)];
                $body     = 'Oferta: ' . money($amount, $currency);
                break;

            case 'date':
                $when = strtotime((string) ($data['datetime'] ?? ''));
                if ($when === false || $when < time() - 300) {
                    return ['ok' => false, 'error' => 'Elige una fecha y hora futuras.'];
                }
                $payload = ['datetime' => date('Y-m-d H:i:s', $when), 'note' => mb_substr(trim(strip_tags((string) ($data['note'] ?? ''))), 0, 300)];
                $body    = 'Propuesta de fecha: ' . date_es(date('Y-m-d H:i:s', $when), true);
                break;

            case 'location':
                $lat = $data['lat'] ?? null;
                $lng = $data['lng'] ?? null;
                if (! is_numeric($lat) || ! is_numeric($lng) || ! Geo::isInChile((float) $lat, (float) $lng)) {
                    return ['ok' => false, 'error' => 'La ubicación no es válida.'];
                }
                $payload = ['lat' => round((float) $lat, 5), 'lng' => round((float) $lng, 5), 'label' => mb_substr(trim(strip_tags((string) ($data['label'] ?? 'Punto de encuentro'))), 0, 120)];
                $body    = 'Ubicación compartida';
                break;

            case 'quote':
                $quote = service('quotes')->find((int) ($data['quote_id'] ?? 0));
                if ($quote === null || ($quote->professional_id !== $sender->id)) {
                    return ['ok' => false, 'error' => 'La cotización no es válida.'];
                }
                $payload = ['quote_id' => $quote->id, 'price' => $quote->price, 'currency' => $quote->currency];
                $body    = 'Cotización: ' . money($quote->price, $quote->currency);
                break;
        }

        // Moderación de texto: se bloquea lo grave y se marca lo sospechoso (estafas, pagos fuera de la plataforma).
        if ($type === 'text' || ($body !== null && $type === 'file')) {
            $analysis = service('textModeration')->analyze((string) $body, ['public' => false]);
            if ($analysis['decision'] === 'reject') {
                service('audit')->log('chat_message_blocked', 'conversation', $conversation->id, [], ['score' => $analysis['score']], [], $sender->id);

                return ['ok' => false, 'error' => 'Tu mensaje contiene contenido que no cumple nuestras políticas.'];
            }
            $codes = array_column($analysis['flags'], 'code');
            if (array_intersect($codes, ['scam', 'off_platform', 'suspicious_link', 'pii_rut'])) {
                $flags = array_values(array_intersect($codes, ['scam', 'off_platform', 'suspicious_link', 'pii_rut']));
            }
        }

        $id = model(MessageModel::class)->insert([
            'conversation_id' => $conversation->id, 'sender_id' => $sender->id, 'type' => $type, 'body' => $body,
            'media_asset_id' => $mediaId, 'payload' => $payload, 'flags' => $flags,
        ], true);

        $this->afterSend($conversation, $sender, (int) $id, $type, $body);

        return ['ok' => true, 'message' => $this->present(model(MessageModel::class)->find($id), $sender->id)];
    }

    /**
     * Mensajes posteriores a `$afterId` (polling) y marca como leídos los de la contraparte.
     *
     * @return list<array<string, mixed>>
     */
    public function messagesAfter(Conversation $conversation, int $userId, int $afterId = 0, int $limit = 100): array
    {
        $rows = model(MessageModel::class)->where('conversation_id', $conversation->id)->where('id >', $afterId)->orderBy('id', 'ASC')->findAll($limit);
        $this->markRead($conversation, $userId);

        return array_map(fn (Message $m): array => $this->present($m, $userId), $rows);
    }

    public function markRead(Conversation $conversation, int $userId): void
    {
        $isInitiator = $conversation->initiator_id === $userId;
        model(ConversationModel::class)->update($conversation->id, [$isInitiator ? 'initiator_unread' : 'recipient_unread' => 0]);

        model(MessageModel::class)->where('conversation_id', $conversation->id)->where('sender_id !=', $userId)->where('read_at', null)
            ->set(['read_at' => now_db()])->update();
    }

    public function archive(Conversation $conversation, int $userId, bool $archived = true): void
    {
        model(ConversationModel::class)->update($conversation->id, [$conversation->initiator_id === $userId ? 'initiator_archived' : 'recipient_archived' => $archived ? 1 : 0]);
    }

    // ------------------------------------------------------------------
    // Bloqueo
    // ------------------------------------------------------------------

    public function block(int $userId, int $targetId, ?string $reason = null): bool
    {
        if ($userId === $targetId) {
            return false;
        }

        $model = model(UserBlockModel::class);
        if ($model->where(['user_id' => $userId, 'blocked_user_id' => $targetId])->countAllResults() === 0) {
            $model->insert(['user_id' => $userId, 'blocked_user_id' => $targetId, 'reason' => $reason ? mb_substr(strip_tags($reason), 0, 190) : null]);
            service('audit')->log('user_blocked', 'user', $targetId, [], [], [], $userId);
        }

        return true;
    }

    public function unblock(int $userId, int $targetId): void
    {
        model(UserBlockModel::class)->where(['user_id' => $userId, 'blocked_user_id' => $targetId])->delete();
    }

    public function isBlockedBetween(int $a, int $b): bool
    {
        return model(UserBlockModel::class)->groupStart()
            ->groupStart()->where('user_id', $a)->where('blocked_user_id', $b)->groupEnd()
            ->orGroupStart()->where('user_id', $b)->where('blocked_user_id', $a)->groupEnd()
            ->groupEnd()->countAllResults() > 0;
    }

    public function hasBlocked(int $userId, int $targetId): bool
    {
        return model(UserBlockModel::class)->where(['user_id' => $userId, 'blocked_user_id' => $targetId])->countAllResults() > 0;
    }

    // ------------------------------------------------------------------
    // Presentación
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function present(Message $message, int $viewerId): array
    {
        $media = null;
        if ($message->media_asset_id !== null) {
            $asset = model(\App\Models\MediaAssetModel::class)->find($message->media_asset_id);
            if ($asset !== null && empty($asset->raw('deleted_at'))) {
                $isImage = $asset->kind === 'image';
                $media   = [
                    'uuid' => $asset->uuid, 'name' => $asset->original_name, 'mime' => $asset->mime, 'bytes' => $asset->bytes, 'kind' => $asset->kind,
                    'url' => site_url('media/' . $asset->uuid . ($isImage ? '/medium' : '/download')),
                    'full_url' => site_url('media/' . $asset->uuid . ($isImage ? '/large' : '/download')),
                    'ready' => ! $isImage || ! empty($asset->raw('medium_path')),
                    'visible' => ! $isImage || $asset->isPubliclyVisible() || $message->sender_id === $viewerId,
                ];
            }
        }

        $flags = $message->flags ?? [];

        return [
            'id' => $message->id, 'mine' => $message->sender_id === $viewerId, 'sender_id' => $message->sender_id, 'type' => $message->type,
            'body' => $message->body, 'payload' => $message->payload, 'media' => $media,
            'warning' => $flags !== [] ? config('Moderation')->safetyWarning : null,
            'read' => ! empty($message->raw('read_at')), 'at' => (string) $message->created_at, 'time' => date('H:i', strtotime((string) $message->created_at)),
            'day' => date_es((string) $message->created_at),
        ];
    }

    // ------------------------------------------------------------------

    private function afterSend(Conversation $conversation, User $sender, int $messageId, string $type, ?string $body): void
    {
        $isInitiator = $conversation->initiator_id === $sender->id;
        $preview     = match ($type) {
            'image'    => 'Imagen', 'file' => 'Archivo adjunto', 'offer' => (string) $body, 'date' => 'Propuesta de fecha',
            'location' => 'Ubicación compartida', 'quote' => (string) $body, default => (string) $body,
        };

        $recipientColumn = $isInitiator ? 'recipient_unread' : 'initiator_unread';
        $previousUnread  = (int) $conversation->{$recipientColumn};

        $builder = db_connect()->table('conversations')->where('id', $conversation->id);
        $builder->set($recipientColumn, $recipientColumn . ' + 1', false);
        $builder->set([
            'last_message_id' => $messageId, 'last_message_at' => now_db(), 'last_message_preview' => mb_substr($preview, 0, 160),
            ($isInitiator ? 'recipient_archived' : 'initiator_archived') => 0, 'updated_at' => now_db(),
        ]);
        $builder->update();

        // Webhook: uno por mensaje (el aviso en la plataforma, en cambio, es uno por ráfaga).
        $recipient = $conversation->otherParticipantId($sender->id);
        service('webhooks')->dispatch($recipient, 'message.received', [
            'conversation_id' => $conversation->id, 'message_id' => $messageId, 'listing_id' => $conversation->raw('listing_id'), 'type' => $type,
            'from' => Identity::displayName($sender->first_name, $sender->last_name, (service('users')->profile($sender->id)['display_name_mode'] ?? 'full'), service('users')->profile($sender->id)['alias'] ?? null),
            'text' => $type === 'text' ? mb_substr((string) $body, 0, 500) : null,
        ]);

        // Un aviso por ráfaga: solo si el destinatario no tenía mensajes sin leer.
        if ($previousUnread === 0) {
            $recipientId = $conversation->otherParticipantId($sender->id);
            $profile     = service('users')->profile($sender->id);
            $name        = Identity::displayName($sender->first_name, $sender->last_name, $profile['display_name_mode'] ?? 'full', $profile['alias'] ?? null);
            service('notifications')->notify($recipientId, 'new_message', [
                'title' => 'Nuevo mensaje de ' . $name, 'body' => mb_substr($preview, 0, 140), 'url' => site_url('cuenta/mensajes/' . $conversation->id),
                'data' => ['sender' => $name],
            ]);
        }
    }
}
