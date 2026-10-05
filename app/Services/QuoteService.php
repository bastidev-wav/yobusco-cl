<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Listing;
use App\Entities\Quote;
use App\Entities\User;
use App\Enums\ListingType;
use App\Libraries\MoneyInput;
use App\Models\ListingModel;
use App\Models\MediaAssetModel;
use App\Models\QuoteAttachmentModel;
use App\Models\QuoteModel;
use App\Models\RequestModel;

/**
 * Cotizaciones de profesionales/empresas a solicitudes ("Estoy buscando").
 * El solicitante puede comparar, guardar, aceptar o rechazar. Al aceptar se abre una
 * operación (Deal) que habilita las reseñas.
 */
class QuoteService
{
    /**
     * @param array<string, mixed> $input price, currency, description, estimated_date, duration_text, conditions, included_services, valid_until, service_listing_id, attachments[]
     *
     * @return array{ok: bool, errors: array<string, string>, quote?: Quote}
     */
    public function send(User $professional, Listing $request, array $input): array
    {
        $errors = [];

        if (! service('permissions')->roleHas($professional->role_id, 'quotes.send')) {
            return ['ok' => false, 'errors' => ['_' => 'Crea tu perfil profesional para enviar cotizaciones.']];
        }
        if ($request->type !== ListingType::REQUEST->value || ! $request->isPublished()) {
            return ['ok' => false, 'errors' => ['_' => 'Esta solicitud ya no está disponible.']];
        }
        if ($request->isOwnedBy($professional->id)) {
            return ['ok' => false, 'errors' => ['_' => 'No puedes cotizar tu propia solicitud.']];
        }

        $req = model(RequestModel::class)->find($request->id);
        if ($req === null || $req['request_state'] !== 'open') {
            return ['ok' => false, 'errors' => ['_' => 'Esta solicitud ya tiene una cotización aceptada o fue cerrada.']];
        }

        $model    = model(QuoteModel::class);
        $existing = $model->where(['request_id' => $request->id, 'professional_id' => $professional->id])->first();

        if ($existing === null) {
            $gate = service('featureGate')->canSendQuote($professional->id);
            if (! $gate->allowed) {
                return ['ok' => false, 'errors' => ['_' => $gate->reason]];
            }

            $max   = (int) service('settings')->get('quotes.max_per_request', 15);
            $count = $model->where('request_id', $request->id)->whereIn('status', ['sent', 'viewed', 'saved', 'accepted'])->countAllResults();
            if ($count >= $max) {
                return ['ok' => false, 'errors' => ['_' => 'Esta solicitud ya recibió el máximo de cotizaciones.']];
            }
        } elseif (! in_array($existing->status, ['sent', 'viewed', 'saved', 'withdrawn'], true)) {
            return ['ok' => false, 'errors' => ['_' => 'Ya no puedes modificar esta cotización.']];
        }

        $price = MoneyInput::parse($input['price'] ?? null);
        if ($price === null || $price === false || $price <= 0) {
            $errors['price'] = 'Indica un precio válido.';
        }

        $currency = in_array($input['currency'] ?? 'CLP', ['CLP', 'UF', 'USD'], true) ? $input['currency'] ?? 'CLP' : 'CLP';

        $description = trim(strip_tags((string) ($input['description'] ?? '')));
        if (mb_strlen($description) < 20) {
            $errors['description'] = 'Describe tu propuesta (mínimo 20 caracteres).';
        } elseif (mb_strlen($description) > 3000) {
            $errors['description'] = 'La descripción es demasiado larga.';
        }

        $date = trim((string) ($input['estimated_date'] ?? ''));
        if ($date !== '' && (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false || strtotime($date) < strtotime('today'))) {
            $errors['estimated_date'] = 'La fecha debe ser válida y no puede estar en el pasado.';
        }

        $validUntil = trim((string) ($input['valid_until'] ?? ''));
        if ($validUntil === '') {
            $validUntil = date('Y-m-d', strtotime('+14 days'));
        } elseif (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $validUntil) || strtotime($validUntil) < strtotime('today')) {
            $errors['valid_until'] = 'La vigencia debe ser una fecha futura.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        // Moderación de texto: se ocultan datos de contacto y se rechaza contenido grave.
        $text      = service('textModeration');
        $conditions = trim(strip_tags((string) ($input['conditions'] ?? '')));
        $analysis  = $text->analyze($description . "\n" . $conditions, ['public' => true]);
        if ($analysis['decision'] === 'reject') {
            return ['ok' => false, 'errors' => ['description' => 'Tu propuesta contiene contenido que no cumple nuestras políticas. Reescríbela e inténtalo de nuevo.']];
        }
        $description = $text->maskPii($description);
        $conditions  = $text->maskPii($conditions);

        $included = array_values(array_filter(array_map(
            static fn ($l): string => mb_substr(trim(strip_tags((string) $l)), 0, 140),
            is_array($input['included_services'] ?? null) ? $input['included_services'] : (preg_split('/\r\n|\r|\n/', (string) ($input['included_services'] ?? '')) ?: []),
        ), static fn (string $l): bool => $l !== ''));

        $serviceId = (int) ($input['service_listing_id'] ?? 0) ?: null;
        if ($serviceId !== null && model(ListingModel::class)->where(['id' => $serviceId, 'user_id' => $professional->id])->countAllResults() === 0) {
            $serviceId = null;
        }

        $match = $this->matchScore($request, $professional->id, $serviceId);

        $data = [
            'request_id' => $request->id, 'professional_id' => $professional->id, 'service_listing_id' => $serviceId,
            'price' => $price, 'currency' => $currency, 'description' => $description, 'estimated_date' => $date !== '' ? $date : null,
            'duration_text' => mb_substr(trim(strip_tags((string) ($input['duration_text'] ?? ''))), 0, 100) ?: null,
            'conditions' => $conditions !== '' ? mb_substr($conditions, 0, 2000) : null, 'included_services' => array_slice($included, 0, 15) ?: null,
            'valid_until' => $validUntil, 'status' => 'sent', 'match_score' => $match,
        ];

        if ($existing === null) {
            $id = $model->insert($data, true);
            db_connect()->table('listings')->where('id', $request->id)->set('quotes_count', 'quotes_count + 1', false)->update();
            db_connect()->table('professional_profiles')->where('user_id', $professional->id)->set('quotes_sent', 'quotes_sent + 1', false)->update();
            service('analytics')->track('send_quote', ['user_id' => $professional->id, 'listing_id' => $request->id, 'category_id' => $request->category_id, 'value' => $price]);

            $this->attach((int) $id, $professional->id, (array) ($input['attachments'] ?? []));

            service('notifications')->notify($request->user_id, 'new_quote', [
                'title' => 'Recibiste una nueva cotización', 'body' => $this->professionalName($professional) . ' cotizó «' . $request->title . '» por ' . money($price, $currency),
                'url' => site_url('cuenta/solicitudes/' . $request->id . '/cotizaciones'), 'data' => ['request_id' => $request->id, 'quote_id' => (int) $id],
            ]);
            service('webhooks')->dispatch($request->user_id, 'quote.received', [
                'quote_id' => (int) $id, 'request' => ['id' => $request->id, 'title' => $request->title, 'url' => $request->url()],
                'professional' => $this->professionalName($professional), 'price' => $price, 'currency' => $currency,
            ]);
        } else {
            $id = $existing->id;
            $model->update($id, $data);
            $this->attach($id, $professional->id, (array) ($input['attachments'] ?? []));
        }

        service('audit')->log($existing === null ? 'quote_sent' : 'quote_updated', 'quote', (int) $id, [], ['price' => $price], [], $professional->id);

        return ['ok' => true, 'errors' => [], 'quote' => $model->find($id)];
    }

    /**
     * Cotizaciones de una solicitud, con datos públicos del profesional, para compararlas.
     *
     * @return list<array<string, mixed>>
     */
    public function forRequest(Listing $request): array
    {
        $rows = db_connect()->table('quotes q')
            ->select('q.*, u.first_name, u.last_name, u.uuid AS user_uuid, u.identity_verified_at, u.business_verified_at, u.email_verified_at, '
                . 'p.display_name_mode, p.alias, p.rating_avg, p.rating_count, p.deals_completed, pp.slug AS pro_slug, pp.headline, '
                . "(SELECT m.uuid FROM media_assets m WHERE m.id = p.avatar_media_id AND m.moderation_status IN ('safe','suspicious') AND m.deleted_at IS NULL) AS avatar_uuid")
            ->join('users u', 'u.id = q.professional_id')
            ->join('user_profiles p', 'p.user_id = u.id', 'left')
            ->join('professional_profiles pp', 'pp.user_id = u.id', 'left')
            ->where('q.request_id', $request->id)->whereNotIn('q.status', ['withdrawn'])
            ->orderBy('FIELD(q.status, \'accepted\', \'saved\', \'sent\', \'viewed\', \'rejected\', \'expired\')', '', false)->orderBy('q.match_score', 'DESC')->orderBy('q.price', 'ASC')
            ->get()->getResultArray();

        foreach ($rows as &$row) {
            $row['included_services'] = json_decode((string) ($row['included_services'] ?? '[]'), true) ?: [];
            $row['price_clp']         = service('currency')->toClp((float) $row['price'], $row['currency']);
            $row['display_name']      = \App\Libraries\Identity::displayName($row['first_name'], $row['last_name'], $row['display_name_mode'] ?? 'full', $row['alias'] ?? null);
        }

        return $rows;
    }

    /**
     * Cotizaciones enviadas por un profesional.
     *
     * @return list<array<string, mixed>>
     */
    public function forProfessional(int $userId, int $limit = 50): array
    {
        return db_connect()->table('quotes q')->select('q.*, l.title AS request_title, l.slug AS request_slug, l.status AS request_status, c.name AS commune_name')
            ->join('listings l', 'l.id = q.request_id')->join('communes c', 'c.id = l.commune_id', 'left')
            ->where('q.professional_id', $userId)->orderBy('q.id', 'DESC')->limit($limit)->get()->getResultArray();
    }

    public function find(int $id): ?Quote
    {
        return model(QuoteModel::class)->find($id);
    }

    /** El solicitante abre la cotización: se marca como vista. */
    public function markViewed(Quote $quote, int $ownerId): void
    {
        if ($quote->status === 'sent' && $this->ownsRequest($quote, $ownerId)) {
            model(QuoteModel::class)->update($quote->id, ['status' => 'viewed', 'viewed_at' => now_db()]);
        }
    }

    public function toggleSaved(Quote $quote, int $ownerId): bool
    {
        if (! $this->ownsRequest($quote, $ownerId) || ! $quote->isOpen()) {
            return false;
        }

        $saved = ! $quote->is_saved;
        model(QuoteModel::class)->update($quote->id, ['is_saved' => $saved ? 1 : 0, 'status' => $saved ? 'saved' : 'viewed']);

        return true;
    }

    /**
     * Acepta una cotización: rechaza las demás, cierra la solicitud y abre la operación.
     *
     * @return array{ok: bool, error?: string}
     */
    public function accept(Quote $quote, int $ownerId): array
    {
        $request = service('listings')->find($quote->request_id);
        if ($request === null || ! $request->isOwnedBy($ownerId)) {
            return ['ok' => false, 'error' => 'No puedes aceptar esta cotización.'];
        }
        if (! $quote->isOpen()) {
            return ['ok' => false, 'error' => 'Esta cotización ya no está disponible.'];
        }
        if (! empty($quote->valid_until) && strtotime((string) $quote->valid_until) < strtotime('today')) {
            return ['ok' => false, 'error' => 'La cotización venció. Pide al profesional que la renueve.'];
        }

        $db = db_connect();
        $db->transStart();

        // Se vuelve a leer con bloqueo de fila: la entidad recibida puede estar desactualizada y dos aceptaciones
        // simultáneas (doble clic, dos pestañas) no deben abrir dos operaciones.
        $locked = $db->query('SELECT status FROM quotes WHERE id = ? FOR UPDATE', [$quote->id])->getRowArray();
        $state  = $db->query('SELECT request_state FROM requests WHERE listing_id = ? FOR UPDATE', [$quote->request_id])->getRowArray();
        if ($locked === null || ! in_array($locked['status'], ['sent', 'viewed', 'saved'], true) || ($state['request_state'] ?? 'open') !== 'open') {
            $db->transComplete();

            return ['ok' => false, 'error' => 'Esta cotización ya no está disponible.'];
        }

        model(QuoteModel::class)->update($quote->id, ['status' => 'accepted', 'responded_at' => now_db()]);
        $others = model(QuoteModel::class)->where('request_id', $quote->request_id)->where('id !=', $quote->id)->whereIn('status', ['sent', 'viewed', 'saved'])->findAll();
        model(QuoteModel::class)->where('request_id', $quote->request_id)->where('id !=', $quote->id)->whereIn('status', ['sent', 'viewed', 'saved'])
            ->set(['status' => 'rejected', 'responded_at' => now_db(), 'reject_reason' => 'El solicitante eligió otra propuesta.'])->update();
        model(RequestModel::class)->update($quote->request_id, ['request_state' => 'in_progress', 'accepted_quote_id' => $quote->id]);
        $deal = service('deals')->openForQuote($quote, $request, $ownerId);

        $db->transComplete();

        db_connect()->table('professional_profiles')->where('user_id', $quote->professional_id)->set(['quotes_accepted' => 'quotes_accepted + 1', 'conversions' => 'conversions + 1'], null, false)->update();
        db_connect()->table('listings')->where('id', $request->id)->set('conversions_count', 'conversions_count + 1', false)->update();
        service('analytics')->track('accept_quote', ['user_id' => $ownerId, 'listing_id' => $request->id, 'category_id' => $request->category_id, 'value' => $quote->price]);
        service('audit')->log('quote_accepted', 'quote', $quote->id, [], ['deal_id' => $deal->id], [], $ownerId);

        service('notifications')->notify($quote->professional_id, 'quote_accepted', [
            'title' => '¡Aceptaron tu cotización!', 'body' => 'Tu propuesta para «' . $request->title . '» fue aceptada. Coordina los detalles por el chat.',
            'url' => site_url('cuenta/mensajes'),
        ]);
        foreach ($others as $other) {
            service('notifications')->notify($other->professional_id, 'quote_rejected', [
                'title' => 'El solicitante eligió otra propuesta', 'body' => 'Gracias por cotizar «' . $request->title . '».', 'url' => site_url('solicitudes'),
            ], false);
        }

        return ['ok' => true];
    }

    public function reject(Quote $quote, int $ownerId, ?string $reason = null): bool
    {
        if (! $this->ownsRequest($quote, $ownerId) || ! $quote->isOpen()) {
            return false;
        }

        model(QuoteModel::class)->update($quote->id, [
            'status' => 'rejected', 'responded_at' => now_db(), 'reject_reason' => $reason ? mb_substr(trim(strip_tags($reason)), 0, 255) : null,
        ]);
        service('notifications')->notify($quote->professional_id, 'quote_rejected', [
            'title' => 'Tu cotización no fue seleccionada', 'body' => $reason ?: 'El solicitante decidió no avanzar con esta propuesta.', 'url' => site_url('cuenta/profesional'),
        ], false);

        return true;
    }

    public function withdraw(Quote $quote, int $professionalId): bool
    {
        if ($quote->professional_id !== $professionalId || ! $quote->isOpen()) {
            return false;
        }

        model(QuoteModel::class)->update($quote->id, ['status' => 'withdrawn', 'responded_at' => now_db()]);

        return true;
    }

    /** Vence cotizaciones cuya vigencia terminó. */
    public function expireDue(): int
    {
        model(QuoteModel::class)->whereIn('status', ['sent', 'viewed', 'saved'])->where('valid_until <', date('Y-m-d'))->set(['status' => 'expired'])->update();

        return db_connect()->affectedRows();
    }

    /** @return list<array<string, mixed>> adjuntos de una cotización */
    public function attachments(int $quoteId): array
    {
        return db_connect()->table('quote_attachments qa')->select('m.id, m.uuid, m.original_name, m.mime, m.bytes')
            ->join('media_assets m', 'm.id = qa.media_asset_id AND m.deleted_at IS NULL')->where('qa.quote_id', $quoteId)->get()->getResultArray();
    }

    // ------------------------------------------------------------------

    /**
     * @param list<int|string> $mediaIds
     */
    private function attach(int $quoteId, int $ownerId, array $mediaIds): void
    {
        foreach (array_slice(array_unique(array_map('intval', $mediaIds)), 0, 5) as $mediaId) {
            $asset = model(MediaAssetModel::class)->where(['id' => $mediaId, 'owner_user_id' => $ownerId])->first();
            if ($asset === null) {
                continue;
            }
            $exists = model(QuoteAttachmentModel::class)->where(['quote_id' => $quoteId, 'media_asset_id' => $mediaId])->countAllResults();
            if ($exists === 0) {
                model(QuoteAttachmentModel::class)->insert(['quote_id' => $quoteId, 'media_asset_id' => $mediaId]);
            }
        }
    }

    private function matchScore(Listing $request, int $professionalId, ?int $serviceId): ?float
    {
        $offer = $serviceId !== null
            ? model(ListingModel::class)->find($serviceId)
            : model(ListingModel::class)->where(['user_id' => $professionalId, 'type' => ListingType::SERVICE->value, 'status' => 'published'])->orderBy('id', 'DESC')->first();

        return $offer !== null ? service('matching')->score($request, $offer)['total'] : null;
    }

    private function ownsRequest(Quote $quote, int $ownerId): bool
    {
        $request = service('listings')->find($quote->request_id);

        return $request !== null && $request->isOwnedBy($ownerId);
    }

    private function professionalName(User $user): string
    {
        $profile = service('users')->profile($user->id);

        return \App\Libraries\Identity::displayName($user->first_name, $user->last_name, $profile['display_name_mode'] ?? 'full', $profile['alias'] ?? null);
    }
}
