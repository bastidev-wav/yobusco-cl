<?php

declare(strict_types=1);

namespace App\Entities;

use App\Enums\ListingStatus;
use App\Enums\ListingType;
use CodeIgniter\I18n\Time;

/**
 * Publicación (producto, servicio, solicitud, empleo, propiedad, negocio u otro).
 *
 * Las columnas `exact_lat/exact_lng/address_private` son PRIVADAS: no deben
 * exponerse en vistas públicas ni en respuestas JSON.
 */
class Listing extends BaseEntity
{
    protected $dates = [
        'created_at', 'updated_at', 'deleted_at', 'published_at', 'expires_at', 'renewed_at', 'closed_at',
        'featured_until', 'promoted_until', 'sponsored_until',
    ];

    protected $casts = [
        'id'                => 'integer',
        'user_id'           => 'integer',
        'category_id'       => '?integer',
        'subcategory_id'    => '?integer',
        'region_id'         => '?integer',
        'commune_id'        => '?integer',
        'price'             => '?float',
        'price_clp'         => '?integer',
        'lat'               => '?float',
        'lng'               => '?float',
        'exact_lat'         => '?float',
        'exact_lng'         => '?float',
        'show_phone'        => 'boolean',
        'moderation_score'  => '?float',
        'views_count'       => 'integer',
        'favorites_count'   => 'integer',
        'contacts_count'    => 'integer',
        'conversions_count' => 'integer',
        'impressions_count' => 'integer',
        'quotes_count'      => 'integer',
        'reports_count'     => 'integer',
        'risk_score'        => 'integer',
        'wizard_step'       => 'integer',
    ];

    public function typeEnum(): ListingType
    {
        return ListingType::from($this->attributes['type']);
    }

    public function statusEnum(): ListingStatus
    {
        return ListingStatus::from($this->attributes['status']);
    }

    public function isPublished(): bool
    {
        return ($this->attributes['status'] ?? '') === ListingStatus::PUBLISHED->value;
    }

    public function isDraft(): bool
    {
        return ($this->attributes['status'] ?? '') === ListingStatus::DRAFT->value;
    }

    public function isOwnedBy(?int $userId): bool
    {
        return $userId !== null && (int) $this->attributes['user_id'] === $userId;
    }

    public function isRequest(): bool
    {
        return $this->typeEnum()->isRequest();
    }

    public function isProperty(): bool
    {
        return $this->typeEnum()->isProperty();
    }

    public function isFeatured(): bool
    {
        return $this->isFuture('featured_until');
    }

    public function isPromoted(): bool
    {
        return $this->isFuture('promoted_until');
    }

    public function isSponsored(): bool
    {
        return $this->isFuture('sponsored_until');
    }

    public function hasPromotion(): bool
    {
        return $this->isFeatured() || $this->isPromoted() || $this->isSponsored();
    }

    public function daysLeft(): ?int
    {
        if (empty($this->attributes['expires_at'])) {
            return null;
        }

        $seconds = strtotime((string) $this->attributes['expires_at']) - time();

        return max((int) ceil($seconds / 86400), 0);
    }

    /** URL pública canónica: /publicacion/{slug}-{id} */
    public function url(): string
    {
        $slug = $this->attributes['slug'] ?: 'publicacion';

        return site_url('publicacion/' . $slug . '-' . $this->attributes['id']);
    }

    public function editUrl(): string
    {
        return site_url('publicar/' . $this->attributes['id']);
    }

    public function publishedAgo(): ?Time
    {
        return empty($this->attributes['published_at']) ? null : Time::parse((string) $this->attributes['published_at']);
    }

    private function isFuture(string $column): bool
    {
        return ! empty($this->attributes[$column]) && strtotime((string) $this->attributes[$column]) > time();
    }
}

