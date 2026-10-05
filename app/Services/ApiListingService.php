<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Listing;
use App\Entities\User;
use App\Enums\ListingType;

/**
 * Publicaciones por API: crea y edita con las MISMAS reglas que el asistente web (cada paso del asistente valida su
 * parte; la API le entrega el mismo conjunto de campos) y presenta las publicaciones como JSON.
 *
 * Campos aceptados (los mismos del formulario web):
 *   comunes   : title, description, category_id, subcategory_id, price, currency, price_mode (fixed|from|negotiable|on_request|free),
 *               commune_id, tags (lista o texto separado por comas), location_precision, address_private, exact_lat, exact_lng, show_phone
 *   productos : item_condition, brand, model, quantity, shipping, deal_type …
 *   servicios : modality, price_unit, includes, experience_years, coverage…, availability…
 *   propiedades: operation, bedrooms, bathrooms, built_area, land_area, parking_spots, common_expenses, features (lista) …
 *   solicitudes: budget_min, budget_max, urgency, requirements …
 *   attr      : objeto con los atributos propios de la categoría
 */
class ApiListingService
{
    /** Pasos del asistente que se saltan (no guardan datos: son controles de la interfaz). */
    private const SKIPPED_STEPS = ['type', 'photos', 'portfolio', 'preview', 'publish'];

    public const MAX_DRAFTS = 20;

    /** Estados en los que se permite editar. */
    private const EDITABLE = ['draft', 'pending', 'published', 'paused', 'rejected'];

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{ok: bool, errors: array<string, string>, listing?: Listing}
     */
    public function create(User $user, array $payload): array
    {
        $type = ListingType::tryFromInsensitive((string) ($payload['type'] ?? ''));
        if ($type === null) {
            return ['ok' => false, 'errors' => ['type' => 'Indica el tipo: PRODUCT, SERVICE, JOB, BUSINESS, OTHER, PROPERTY_SALE, PROPERTY_RENT o REQUEST.']];
        }

        $drafts = model(\App\Models\ListingModel::class, false)->where(['user_id' => $user->id, 'status' => 'draft'])->countAllResults();
        if ($drafts >= self::MAX_DRAFTS) {
            return ['ok' => false, 'errors' => ['_' => 'Tienes demasiados borradores (' . self::MAX_DRAFTS . '). Publica o elimina alguno antes de crear otro.']];
        }

        $listing = service('listings')->createDraft($user, $type);

        // Para propiedades la operación (venta/arriendo) define el tipo: se deduce del tipo pedido si no viene.
        if ($type->isProperty() && empty($payload['operation'])) {
            $payload['operation'] = $type === ListingType::PROPERTY_RENT ? 'rent' : 'sale';
        }

        $result = $this->apply($listing, $payload, $user);

        return ['ok' => $result['ok'], 'errors' => $result['errors'], 'listing' => $result['listing']];
    }

    /**
     * Aplica los campos recibidos recorriendo los pasos del asistente del tipo de publicación.
     *
     * @param array<string, mixed> $payload
     *
     * @return array{ok: bool, errors: array<string, string>, listing: Listing}
     */
    public function apply(Listing $listing, array $payload, User $user): array
    {
        if (! in_array($listing->status, self::EDITABLE, true)) {
            return ['ok' => false, 'errors' => ['_' => 'Una publicación ' . $listing->status . ' no se puede editar.'], 'listing' => $listing];
        }

        $input  = $this->normalize($payload);
        $wizard = service('listingWizard');
        $errors = [];

        // El tipo de propiedades puede cambiar al fijar la operación: los pasos se recalculan en cada vuelta.
        foreach ($wizard->steps($listing) as $step) {
            if (in_array($step['key'], self::SKIPPED_STEPS, true)) {
                continue;
            }

            $result  = $wizard->save($listing, $step['key'], $input, $user, false);
            $errors += $result['errors'];
            $listing = $result['listing'];
        }

        // Contacto: el teléfono solo se muestra si está verificado (lo valida el asistente).
        if (array_key_exists('show_phone', $payload)) {
            $contact = $wizard->save($listing, 'contact', $input + ['_contact' => '1'], $user, false);
            $errors += $contact['errors'];
            $listing = $contact['listing'];
        }

        if ($errors === [] && in_array($listing->status, ['published', 'paused'], true)) {
            service('listings')->recheckAfterEdit($listing);
            $listing = service('listings')->find($listing->id);
        }

        return ['ok' => $errors === [], 'errors' => $errors, 'listing' => $listing];
    }

    /**
     * El JSON usa listas y booleanos; el asistente espera lo que manda un formulario HTML.
     *
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function normalize(array $payload): array
    {
        unset($payload['type'], $payload['status'], $payload['user_id'], $payload['id']);   // no se pueden fijar por API

        if (isset($payload['tags']) && is_array($payload['tags'])) {
            $payload['tags'] = implode(',', array_map('strval', $payload['tags']));
        }

        foreach ($payload as $key => $value) {
            if (is_bool($value)) {
                $payload[$key] = $value ? '1' : '';
            } elseif (is_int($value) || is_float($value)) {
                $payload[$key] = (string) $value;
            }
        }

        return $payload;
    }

    // ------------------------------------------------------------------
    // Presentación
    // ------------------------------------------------------------------

    /**
     * Publicación del propio usuario (completa incluye datos privados: dirección y punto exacto son SUYOS).
     * Con $full = false solo el resumen (listados).
     *
     * @return array<string, mixed>
     */
    public function presentOwn(Listing $listing, bool $full = true): array
    {
        if (! $full) {
            return $this->base($listing) + ['moderation' => ['status' => $listing->raw('moderation_status'), 'rejection_reason' => $listing->raw('rejection_reason')]];
        }

        $details = service('listingDetails')->load($listing);

        return $this->base($listing) + [
            'moderation' => ['status' => $listing->raw('moderation_status'), 'rejection_reason' => $listing->raw('rejection_reason')],
            'private'    => [
                'address' => $listing->raw('address_private'), 'exact_lat' => $listing->raw('exact_lat'), 'exact_lng' => $listing->raw('exact_lng'),
                'contact_phone' => $listing->raw('contact_phone'),
            ],
            'details' => ['product' => $details['product'], 'service' => $details['service'], 'request' => $details['request'], 'property' => $details['property'], 'features' => $details['features'], 'attributes' => $details['attributes']],
            'images'  => $this->images($listing, false),
        ];
    }

    /**
     * Ficha pública resumida (resultados de búsqueda): nunca incluye datos privados ni de contacto.
     *
     * @return array<string, mixed>
     */
    public function presentPublic(Listing $listing): array
    {
        $cover = $listing->raw('cover_uuid');

        return [
            'id' => $listing->id, 'type' => $listing->type, 'title' => $listing->title, 'slug' => $listing->slug, 'url' => $listing->url(),
            'description' => \App\Libraries\Text::excerpt((string) $listing->description, 280),
            'price' => $this->price($listing),
            'location' => ['commune' => $listing->raw('commune_name'), 'region' => $listing->raw('region_name'), 'lat' => $listing->raw('lat'), 'lng' => $listing->raw('lng')],
            'category' => $listing->raw('category_name'), 'subcategory' => $listing->raw('subcategory_name'),
            'cover' => $cover ? media_url((string) $cover, 'medium') : null,
            'featured' => $listing->isFeatured(), 'published_at' => $this->date($listing->published_at),
        ];
    }

    /** @return array<string, mixed> */
    private function base(Listing $listing): array
    {
        $category = $listing->category_id !== null ? service('categories')->category($listing->category_id) : null;
        $sub      = $listing->subcategory_id !== null ? service('categories')->subcategory($listing->subcategory_id) : null;
        $commune  = service('geo')->commune($listing->commune_id);

        return [
            'id' => $listing->id, 'type' => $listing->type, 'status' => $listing->status,
            'title' => $listing->title, 'description' => $listing->description, 'url' => $listing->url(),
            'category' => $category !== null ? ['id' => (int) $category['id'], 'name' => $category['name'], 'slug' => $category['slug']] : null,
            'subcategory' => $sub !== null ? ['id' => (int) $sub['id'], 'name' => $sub['name'], 'slug' => $sub['slug']] : null,
            'price' => $this->price($listing),
            'location' => ['commune_id' => $listing->commune_id, 'commune' => $commune['name'] ?? null, 'region_id' => $listing->region_id, 'precision' => $listing->raw('location_precision'), 'lat' => $listing->raw('lat'), 'lng' => $listing->raw('lng')],
            'tags' => $listing->raw('tags') ?? [],
            'stats' => ['views' => $listing->raw('views_count'), 'favorites' => $listing->raw('favorites_count'), 'contacts' => $listing->raw('contacts_count'), 'quotes' => $listing->raw('quotes_count')],
            'dates' => ['created_at' => $this->date($listing->created_at), 'published_at' => $this->date($listing->published_at), 'expires_at' => $this->date($listing->expires_at)],
            'promotion' => ['featured_until' => $this->date($listing->featured_until), 'promoted_until' => $this->date($listing->promoted_until), 'sponsored_until' => $this->date($listing->sponsored_until)],
        ];
    }

    /** @return array<string, mixed> */
    private function price(Listing $listing): array
    {
        return ['amount' => $listing->price, 'currency' => $listing->currency, 'mode' => $listing->raw('price_mode'), 'clp' => $listing->price_clp];
    }

    /** @return list<array<string, mixed>> */
    private function images(Listing $listing, bool $onlyVisible): array
    {
        return array_map(static fn (array $i): array => [
            'id' => (int) $i['media_id'], 'url' => media_url($i['uuid'], 'large'), 'thumb' => media_url($i['uuid'], 'thumb'),
            'width' => $i['width'] !== null ? (int) $i['width'] : null, 'height' => $i['height'] !== null ? (int) $i['height'] : null,
            'primary' => (int) $i['is_primary'] === 1, 'moderation_status' => $i['moderation_status'],
        ], service('images')->listingImages($listing->id, $onlyVisible));
    }

    private function date(mixed $time): ?string
    {
        return $time instanceof \DateTimeInterface ? $time->format('c') : null;
    }
}
