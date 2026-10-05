<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Listing;
use App\Entities\User;
use App\Enums\ListingStatus;
use App\Enums\ListingType;
use App\Jobs\IndexListingJob;
use App\Jobs\MatchListingJob;
use App\Libraries\Geo;
use App\Libraries\Text;
use App\Models\FavoriteModel;
use App\Models\ListingModel;
use App\Models\ListingImageModel;

/**
 * Ciclo de vida de las publicaciones: borrador → validación → moderación (texto, imágenes,
 * antifraude) → publicada / en revisión / rechazada → pausada / vendida / vencida.
 *
 * Reglas clave:
 *  - Los límites del plan se consultan SIEMPRE vía FeatureGateService.
 *  - Los datos de contacto en el texto público se enmascaran.
 *  - La ubicación exacta es privada; públicamente solo se publica un punto aproximado.
 *  - Nada se elimina de forma irreversible por una decisión automática (siempre apelable).
 */
class ListingService
{
    // ------------------------------------------------------------------
    // Lectura
    // ------------------------------------------------------------------

    public function find(int $id): ?Listing
    {
        return model(ListingModel::class)->find($id);
    }

    public function findOwned(int $id, int $userId): ?Listing
    {
        $listing = $this->find($id);

        return $listing !== null && $listing->isOwnedBy($userId) && $listing->status !== 'deleted' ? $listing : null;
    }

    /** Publicación con datos de tarjeta (para detalle público). */
    public function findCard(int $id): ?Listing
    {
        return model(ListingModel::class, false)->cardQuery()->where('listings.id', $id)->first();
    }

    /**
     * Visibilidad pública: publicada y no vencida. El dueño y el personal de moderación
     * pueden ver cualquier estado.
     */
    public function canView(?Listing $listing, ?User $viewer): bool
    {
        if ($listing === null || $listing->status === 'deleted') {
            return false;
        }

        if ($listing->isPublished() && (empty($listing->raw('expires_at')) || strtotime((string) $listing->raw('expires_at')) > time())) {
            return true;
        }

        // Cerradas (vendida/arrendada) siguen siendo visibles con su insignia para no romper enlaces.
        if (in_array($listing->status, ['sold', 'rented'], true)) {
            return true;
        }

        if ($viewer === null) {
            return false;
        }

        return $listing->isOwnedBy($viewer->id) || service('auth')->can('listings.moderate') || service('auth')->can('listings.manage');
    }

    // ------------------------------------------------------------------
    // Creación
    // ------------------------------------------------------------------

    public function createDraft(User $user, ListingType $type): Listing
    {
        $id = model(ListingModel::class)->insert([
            'user_id' => $user->id, 'type' => $type->value, 'status' => ListingStatus::DRAFT->value, 'wizard_step' => 1,
            'currency' => 'CLP', 'price_mode' => 'fixed', 'location_precision' => 'approximate',
            'moderation_status' => 'not_reviewed', 'show_phone' => 0,
        ], true);

        service('analytics')->track('create_listing', ['user_id' => $user->id, 'listing_id' => (int) $id, 'meta' => ['type' => $type->value]]);
        service('audit')->log('listing_draft_created', 'listing', (int) $id, [], ['type' => $type->value], [], $user->id);

        return $this->find((int) $id);
    }

    /**
     * @param array<string, mixed> $fields columnas de listings (solo las permitidas)
     */
    public function update(Listing $listing, array $fields): Listing
    {
        model(ListingModel::class)->update($listing->id, $fields);

        return $this->find($listing->id);
    }

    // ------------------------------------------------------------------
    // Derivados: slug, precio CLP, ubicación pública, texto de búsqueda, hash
    // ------------------------------------------------------------------

    public function refreshDerived(Listing $listing): Listing
    {
        $update = [];
        $fresh  = $this->find($listing->id);

        // Slug estable a partir del título.
        if (! empty($fresh->title)) {
            $update['slug'] = Text::slug($fresh->title, 70);
            $update['content_hash'] = Text::contentHash((string) $fresh->title, (string) $fresh->description);
        }

        // Precio normalizado a CLP (orden y filtros).
        $update['price_clp'] = $fresh->price !== null ? service('currency')->toClp($fresh->price, $fresh->currency) : null;
        if ($fresh->isRequest()) {
            $request = db_connect()->table('requests')->where('listing_id', $fresh->id)->get()->getRowArray();
            $update['price_clp'] = ($request && $request['budget_max'] !== null) ? service('currency')->toClp((float) $request['budget_max'], $request['budget_currency']) : null;
        }

        // Ubicación: centro de la comuna si no hay punto; público aproximado salvo precisión "exacta".
        $commune = $fresh->commune_id !== null ? service('geo')->commune($fresh->commune_id) : null;
        if ($commune !== null) {
            $update['region_id'] = (int) $commune['region_id'];
            $update['city']      = $commune['city'];
        }

        $exactLat = $fresh->exact_lat;
        $exactLng = $fresh->exact_lng;
        $precision = $fresh->location_precision;

        if ($exactLat !== null && $exactLng !== null && $precision !== 'commune') {
            if ($precision === 'exact') {
                [$update['lat'], $update['lng']] = [$exactLat, $exactLng];
            } else {
                [$update['lat'], $update['lng']] = Geo::approximate($exactLat, $exactLng, 'listing-' . $fresh->id, platform()->approxRadiusMeters);
            }
        } elseif ($commune !== null) {
            // Solo comuna: punto fijo del centro de la comuna con leve desplazamiento determinista.
            [$update['lat'], $update['lng']] = Geo::approximate((float) $commune['lat'], (float) $commune['lng'], 'commune-' . $fresh->id, 900);
        }

        model(ListingModel::class)->update($fresh->id, $update);
        service('queue')->dispatch(IndexListingJob::class, ['listing_id' => $fresh->id], 'search');

        return $this->find($fresh->id);
    }

    // ------------------------------------------------------------------
    // Validación de completitud
    // ------------------------------------------------------------------

    /**
     * Revisa que la publicación esté completa para publicarse.
     *
     * @return list<string> mensajes de lo que falta (vacío = completa)
     */
    public function completenessErrors(Listing $listing): array
    {
        $errors = [];
        $type   = $listing->typeEnum();
        $config = platform();

        if (empty($listing->title) || mb_strlen((string) $listing->title) < $config->titleMinLength) {
            $errors[] = "Agrega un título de al menos {$config->titleMinLength} caracteres.";
        }
        if (empty($listing->description) || mb_strlen((string) $listing->description) < $config->descriptionMinLength) {
            $errors[] = "La descripción debe tener al menos {$config->descriptionMinLength} caracteres.";
        }
        if ($listing->category_id === null) {
            $errors[] = 'Selecciona una categoría.';
        }
        if ($listing->commune_id === null) {
            $errors[] = 'Indica la comuna.';
        }

        $images = model(ListingImageModel::class)->where('listing_id', $listing->id)->countAllResults();
        if ($images === 0 && in_array($type, [ListingType::PRODUCT, ListingType::PROPERTY_SALE, ListingType::PROPERTY_RENT], true)) {
            $errors[] = 'Agrega al menos una foto.';
        }

        if (! $type->isRequest() && $type !== ListingType::JOB && $type !== ListingType::BUSINESS && $listing->price_mode === 'fixed' && ($listing->price === null || $listing->price <= 0)) {
            $errors[] = 'Indica el precio (o elige "A convenir" / "Gratis").';
        }

        if ($type->isProperty()) {
            $prop = service('properties')->find($listing->id);
            if ($prop === null) {
                $errors[] = 'Completa las características de la propiedad.';
            }
        }

        return $errors;
    }

    // ------------------------------------------------------------------
    // Publicación y moderación
    // ------------------------------------------------------------------

    /**
     * Envía la publicación al flujo de publicación: valida, aplica límites del plan,
     * modera texto/imágenes, evalúa fraude y decide publicar, revisar o rechazar.
     *
     * @return array{ok: bool, status: string, errors: list<string>, notes: list<string>}
     */
    public function submit(Listing $listing, User $user): array
    {
        $settings = service('settings');

        if (! $listing->isOwnedBy($user->id)) {
            return ['ok' => false, 'status' => $listing->status, 'errors' => ['No puedes publicar este aviso.'], 'notes' => []];
        }

        if (in_array($listing->status, ['published', 'deleted'], true)) {
            return ['ok' => false, 'status' => $listing->status, 'errors' => ['Esta publicación ya está publicada o fue eliminada.'], 'notes' => []];
        }

        $errors = $this->completenessErrors($listing);

        if ($settings->bool('listing.require_email_verified', true) && ! $user->isEmailVerified()) {
            $errors[] = 'Verifica tu correo electrónico para poder publicar.';
        }
        if ($settings->bool('listing.require_phone_verified', false) && ! $user->isPhoneVerified()) {
            $errors[] = 'Verifica tu teléfono para poder publicar.';
        }

        $gate = service('featureGate')->canCreateListing($user->id, $listing->typeEnum(), $listing->id);
        if (! $gate->allowed) {
            $errors[] = $gate->reason;
        }

        if ($errors !== []) {
            return ['ok' => false, 'status' => $listing->status, 'errors' => $errors, 'notes' => []];
        }

        $listing = $this->refreshDerived($listing);

        // Moderación de texto: se enmascaran datos de contacto antes de evaluar.
        $text    = service('textModeration');
        $masked  = $text->maskPii((string) $listing->description);
        $notes   = [];
        if ($masked !== (string) $listing->description) {
            $notes[] = 'Ocultamos teléfonos o correos del texto: usa el chat de YoBusco para que te contacten de forma segura.';
        }

        $analysis = $text->analyzeFields(['title' => (string) $listing->title, 'description' => $masked, 'tags' => implode(' ', $listing->tags ?? [])], ['public' => true]);
        $fraud    = service('fraud')->assess($listing, $analysis);
        $flags    = array_merge($analysis['flags'], $fraud['flags']);
        $score    = min($analysis['score'] + (int) round($fraud['score'] * 0.6), 100);

        model(ListingModel::class)->update($listing->id, [
            'description' => $masked, 'moderation_score' => $score, 'moderation_flags' => $flags,
            'risk_score' => $fraud['score'], 'wizard_step' => 99,
        ]);
        $listing = $this->find($listing->id);

        // Imágenes: si alguna no es visible (en revisión/bloqueada) la publicación espera revisión.
        $images        = service('images')->listingImages($listing->id);
        $imagesPending = array_filter($images, static fn (array $i): bool => ! in_array($i['moderation_status'], ['safe', 'suspicious'], true));
        $imagesBlocked = array_filter($images, static fn (array $i): bool => $i['moderation_status'] === 'blocked');

        service('analytics')->track('publish_listing', ['listing_id' => $listing->id, 'category_id' => $listing->category_id, 'commune_id' => $listing->commune_id, 'meta' => ['score' => $score]]);

        // Decisión
        if ($analysis['decision'] === 'reject' && $analysis['score'] >= (int) config('Moderation')->textRejectThreshold) {
            $this->reject($listing, 'El contenido no cumple nuestras políticas de publicación (' . $this->topFlagLabel($analysis['flags']) . '). Puedes editarlo o apelar la decisión.', null, false);

            return ['ok' => true, 'status' => ListingStatus::REJECTED->value, 'errors' => [], 'notes' => $notes];
        }

        $needsReview = $analysis['decision'] === 'review'
            || $fraud['score'] >= (int) config('Moderation')->fraudReviewScore
            || $imagesPending !== []
            || $imagesBlocked !== []
            || ! $settings->bool('listing.auto_publish_clean', true);

        if ($needsReview) {
            model(ListingModel::class)->update($listing->id, [
                'status' => ListingStatus::PENDING->value, 'moderation_status' => 'flagged', 'rejection_reason' => null,
            ]);
            service('moderation')->enqueue(
                'listing', $listing->id, 'Publicación en revisión', $fraud['score'] > $analysis['score'] ? 'fraud' : 'auto_text',
                $score >= 70 ? 'high' : 'medium', (float) $score, $flags,
            );
            $notes[] = 'Tu publicación está en revisión y se publicará apenas la aprobemos.';
            service('notifications')->notify($user->id, 'listing_pending', ['title' => 'Publicación en revisión', 'body' => (string) $listing->title, 'url' => site_url('cuenta/publicaciones')], false);

            return ['ok' => true, 'status' => ListingStatus::PENDING->value, 'errors' => [], 'notes' => $notes];
        }

        $this->publish($listing, $user->id);

        return ['ok' => true, 'status' => ListingStatus::PUBLISHED->value, 'errors' => [], 'notes' => $notes];
    }

    /**
     * Publica (sin decisión de moderación). Fija vigencia según el plan del dueño.
     */
    public function publish(Listing $listing, ?int $byUserId = null): Listing
    {
        $days = service('featureGate')->listingDurationDays($listing->user_id);

        model(ListingModel::class)->update($listing->id, [
            'status' => ListingStatus::PUBLISHED->value, 'moderation_status' => 'approved', 'rejection_reason' => null,
            'published_at' => now_db(), 'expires_at' => now_db($days * 86400), 'renewed_at' => null, 'wizard_step' => 99,
        ]);

        $fresh = $this->find($listing->id);
        service('queue')->dispatch(IndexListingJob::class, ['listing_id' => $fresh->id], 'search');
        service('queue')->dispatch(MatchListingJob::class, ['listing_id' => $fresh->id], 'matching');
        service('audit')->log('listing_published', 'listing', $fresh->id, [], [], [], $byUserId);
        service('webhooks')->dispatch($fresh->user_id, 'listing.published', ['listing' => ['id' => $fresh->id, 'type' => $fresh->type, 'title' => $fresh->title, 'url' => $fresh->url(), 'expires_at' => $fresh->expires_at?->format('c')]]);

        return $fresh;
    }

    /** Aprobación manual desde moderación o apelación aceptada. */
    public function approve(Listing $listing, ?int $moderatorId = null): Listing
    {
        $fresh = $this->publish($listing, $moderatorId);
        service('notifications')->notify($fresh->user_id, 'listing_approved', [
            'title' => 'Tu publicación fue aprobada', 'body' => (string) $fresh->title, 'url' => $fresh->url(),
        ]);

        return $fresh;
    }

    public function reject(Listing $listing, string $reason, ?int $moderatorId = null, bool $notifyByEmail = true): void
    {
        model(ListingModel::class)->update($listing->id, [
            'status' => ListingStatus::REJECTED->value, 'moderation_status' => 'rejected', 'rejection_reason' => mb_substr($reason, 0, 500),
        ]);
        service('queue')->dispatch(IndexListingJob::class, ['listing_id' => $listing->id], 'search');
        service('audit')->log('listing_rejected', 'listing', $listing->id, [], ['reason' => $reason], [], $moderatorId);
        service('webhooks')->dispatch($listing->user_id, 'listing.rejected', ['listing' => ['id' => $listing->id, 'type' => $listing->type, 'title' => $listing->title, 'url' => $listing->url()], 'reason' => mb_substr($reason, 0, 500)]);
        service('notifications')->notify($listing->user_id, 'listing_rejected', [
            'title' => 'Tu publicación fue rechazada', 'body' => $reason, 'url' => site_url('cuenta/moderacion'),
        ], $notifyByEmail);
    }

    /**
     * Re-evalúa una publicación activa tras una edición (evita publicar limpio y luego cambiar
     * el texto a una estafa). Oculta datos de contacto y, si el texto es riesgoso, la envía
     * a revisión o la rechaza (siempre apelable).
     */
    public function recheckAfterEdit(Listing $listing): void
    {
        if (! in_array($listing->status, ['published', 'paused'], true)) {
            return;
        }

        $text     = service('textModeration');
        $masked   = $text->maskPii((string) $listing->description);
        $analysis = $text->analyzeFields(['title' => (string) $listing->title, 'description' => $masked, 'tags' => implode(' ', $listing->tags ?? [])], ['public' => true]);

        $update = [];
        if ($masked !== (string) $listing->description) {
            $update['description'] = $masked;
        }

        if ($analysis['decision'] === 'reject') {
            model(ListingModel::class)->update($listing->id, $update + ['moderation_score' => $analysis['score'], 'moderation_flags' => $analysis['flags']]);
            $this->reject($listing, 'Los cambios realizados no cumplen nuestras políticas (' . $this->topFlagLabel($analysis['flags']) . '). Puedes editar el contenido o apelar.', null, false);

            return;
        }

        if ($analysis['decision'] === 'review') {
            model(ListingModel::class)->update($listing->id, $update + [
                'status' => ListingStatus::PENDING->value, 'moderation_status' => 'flagged', 'moderation_score' => $analysis['score'], 'moderation_flags' => $analysis['flags'],
            ]);
            service('moderation')->enqueue('listing', $listing->id, 'Edición en revisión', 'auto_text', 'medium', (float) $analysis['score'], $analysis['flags']);
            service('queue')->dispatch(IndexListingJob::class, ['listing_id' => $listing->id], 'search');

            return;
        }

        if ($update !== []) {
            model(ListingModel::class)->update($listing->id, $update);
        }
    }

    /** Publica automáticamente una publicación en revisión si ya no hay impedimentos. */
    public function tryAutoPublish(Listing $listing): bool
    {
        if ($listing->status !== 'pending') {
            return false;
        }

        $images = service('images')->listingImages($listing->id);
        foreach ($images as $img) {
            if (! in_array($img['moderation_status'], ['safe', 'suspicious'], true)) {
                return false;
            }
        }

        $pendingQueue = db_connect()->table('moderation_queue')->where(['item_type' => 'listing', 'item_id' => $listing->id])->whereIn('status', ['pending', 'in_review', 'escalated'])->countAllResults();
        if ($pendingQueue > 0 && $listing->moderation_status === 'flagged') {
            return false;
        }

        $this->approve($listing);

        return true;
    }

    // ------------------------------------------------------------------
    // Estados posteriores
    // ------------------------------------------------------------------

    public function pause(Listing $listing, int $userId): bool
    {
        if (! $listing->isOwnedBy($userId) || ! $listing->isPublished()) {
            return false;
        }

        $this->setStatus($listing, ListingStatus::PAUSED, $userId);

        return true;
    }

    public function resume(Listing $listing, int $userId): array
    {
        if (! $listing->isOwnedBy($userId) || $listing->status !== 'paused') {
            return ['ok' => false, 'error' => 'No se puede reanudar esta publicación.'];
        }

        if (! empty($listing->raw('expires_at')) && strtotime((string) $listing->raw('expires_at')) <= time()) {
            return ['ok' => false, 'error' => 'La publicación venció. Renuévala para volver a mostrarla.'];
        }

        $this->setStatus($listing, ListingStatus::PUBLISHED, $userId);

        return ['ok' => true];
    }

    /**
     * Marca como vendida/arrendada. Si se indica un comprador/arrendatario (con quien
     * conversó), se crea la operación para habilitar reseñas mutuas.
     */
    public function close(Listing $listing, int $userId, ?int $counterpartId = null): bool
    {
        if (! $listing->isOwnedBy($userId) || ! in_array($listing->status, ['published', 'paused'], true)) {
            return false;
        }

        $status = in_array($listing->type, ['PROPERTY_RENT'], true) ? ListingStatus::RENTED : ListingStatus::SOLD;
        model(ListingModel::class)->update($listing->id, ['status' => $status->value, 'closed_at' => now_db()]);
        service('queue')->dispatch(IndexListingJob::class, ['listing_id' => $listing->id], 'search');

        if ($counterpartId !== null && $counterpartId !== $userId) {
            service('deals')->openForListing($listing, $userId, $counterpartId, true);
        }

        service('audit')->log('listing_closed', 'listing', $listing->id, [], ['status' => $status->value], [], $userId);

        return true;
    }

    public function renew(Listing $listing, int $userId): array
    {
        if (! $listing->isOwnedBy($userId) || ! in_array($listing->status, ['expired', 'published', 'paused'], true)) {
            return ['ok' => false, 'error' => 'No se puede renovar esta publicación.'];
        }

        if ($listing->status === 'expired') {
            $gate = service('featureGate')->canCreateListing($userId, $listing->typeEnum(), $listing->id);
            if (! $gate->allowed) {
                return ['ok' => false, 'error' => $gate->reason];
            }
        }

        $days = service('featureGate')->listingDurationDays($userId);
        model(ListingModel::class)->update($listing->id, [
            'status' => ListingStatus::PUBLISHED->value, 'expires_at' => now_db($days * 86400), 'renewed_at' => now_db(),
        ]);
        service('queue')->dispatch(IndexListingJob::class, ['listing_id' => $listing->id], 'search');
        service('audit')->log('listing_renewed', 'listing', $listing->id, [], [], [], $userId);

        return ['ok' => true];
    }

    /** Eliminación lógica (el contenido queda recuperable por soporte; sale del sitio). */
    public function delete(Listing $listing, int $actorId, bool $isStaff = false): bool
    {
        if (! $isStaff && ! $listing->isOwnedBy($actorId)) {
            return false;
        }

        model(ListingModel::class)->update($listing->id, ['status' => ListingStatus::DELETED->value]);
        model(ListingModel::class)->delete($listing->id);
        service('queue')->dispatch(IndexListingJob::class, ['listing_id' => $listing->id, 'remove' => true], 'search');
        service('audit')->log('listing_deleted', 'listing', $listing->id, [], [], ['by_staff' => $isStaff], $actorId);

        return true;
    }

    /**
     * Vence publicaciones cuya fecha de expiración ya pasó (comando programado).
     */
    public function expireDue(): int
    {
        $due = model(ListingModel::class)->where('status', 'published')->where('expires_at <=', now_db())->findAll(500);

        foreach ($due as $listing) {
            model(ListingModel::class)->update($listing->id, ['status' => ListingStatus::EXPIRED->value]);
            service('queue')->dispatch(IndexListingJob::class, ['listing_id' => $listing->id], 'search');
            service('notifications')->notify($listing->user_id, 'listing_expired', [
                'title' => 'Tu publicación venció', 'body' => (string) $listing->title . ' ya no está visible. Renuévala cuando quieras.', 'url' => site_url('cuenta/publicaciones'),
            ]);
        }

        return count($due);
    }

    // ------------------------------------------------------------------
    // Métricas
    // ------------------------------------------------------------------

    /** Cuenta una visita (evita contar al dueño; una vez por sesión y publicación). */
    public function recordView(Listing $listing, ?int $viewerId): void
    {
        if ($viewerId !== null && $listing->isOwnedBy($viewerId)) {
            return;
        }

        $key = 'viewed_' . $listing->id;
        if (session()->get($key)) {
            return;
        }
        session()->set($key, 1);

        db_connect()->table('listings')->where('id', $listing->id)->set('views_count', 'views_count + 1', false)->update();
        service('analytics')->track('view_listing', ['listing_id' => $listing->id, 'category_id' => $listing->category_id, 'commune_id' => $listing->commune_id]);
    }

    public function recordContact(Listing $listing): void
    {
        db_connect()->table('listings')->where('id', $listing->id)->set('contacts_count', 'contacts_count + 1', false)->update();
    }

    // ------------------------------------------------------------------
    // Favoritos
    // ------------------------------------------------------------------

    /**
     * Alterna favorito. Devuelve el estado final.
     *
     * @return array{favorited: bool, count: int}
     */
    public function toggleFavorite(Listing $listing, int $userId): array
    {
        $favorites = model(FavoriteModel::class);
        $existing  = $favorites->where(['user_id' => $userId, 'listing_id' => $listing->id])->first();

        if ($existing !== null) {
            $favorites->where(['user_id' => $userId, 'listing_id' => $listing->id])->delete();
            db_connect()->table('listings')->where('id', $listing->id)->where('favorites_count >', 0)->set('favorites_count', 'favorites_count - 1', false)->update();
            $state = false;
        } else {
            $favorites->insert(['user_id' => $userId, 'listing_id' => $listing->id]);
            db_connect()->table('listings')->where('id', $listing->id)->set('favorites_count', 'favorites_count + 1', false)->update();
            service('analytics')->track('favorite', ['user_id' => $userId, 'listing_id' => $listing->id, 'category_id' => $listing->category_id]);
            $state = true;
        }

        return ['favorited' => $state, 'count' => (int) ($this->find($listing->id)->favorites_count)];
    }

    /** @return list<int> ids de publicaciones favoritas del usuario, entre las indicadas */
    public function favoritedIds(int $userId, array $listingIds): array
    {
        if ($listingIds === []) {
            return [];
        }

        return array_map('intval', array_column(
            model(FavoriteModel::class)->select('listing_id')->where('user_id', $userId)->whereIn('listing_id', $listingIds)->findAll(),
            'listing_id',
        ));
    }

    // ------------------------------------------------------------------

    private function setStatus(Listing $listing, ListingStatus $status, int $actorId): void
    {
        model(ListingModel::class)->update($listing->id, ['status' => $status->value]);
        service('queue')->dispatch(IndexListingJob::class, ['listing_id' => $listing->id], 'search');
        service('audit')->log('listing_' . $status->value, 'listing', $listing->id, [], [], [], $actorId);
    }

    /**
     * @param list<array<string, mixed>> $flags
     */
    private function topFlagLabel(array $flags): string
    {
        usort($flags, static fn (array $a, array $b): int => $b['weight'] <=> $a['weight']);

        return mb_strtolower((string) ($flags[0]['label'] ?? 'contenido no permitido'));
    }
}
