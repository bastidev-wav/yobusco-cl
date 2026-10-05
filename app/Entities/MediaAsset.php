<?php

declare(strict_types=1);

namespace App\Entities;

use App\Enums\ModerationVerdict;

/**
 * Archivo subido (imagen o adjunto). Los originales viven fuera de `public/`.
 */
class MediaAsset extends BaseEntity
{
    protected $dates = ['created_at', 'deleted_at', 'moderated_at'];

    protected $casts = [
        'id'               => 'integer',
        'owner_user_id'    => 'integer',
        'bytes'            => 'integer',
        'width'            => '?integer',
        'height'           => '?integer',
        'moderation_score' => '?float',
    ];

    public function isImage(): bool
    {
        return ($this->attributes['kind'] ?? 'image') === 'image';
    }

    public function verdict(): ModerationVerdict
    {
        return ModerationVerdict::tryFrom((string) ($this->attributes['moderation_status'] ?? '')) ?? ModerationVerdict::MANUAL_REVIEW;
    }

    public function isPubliclyVisible(): bool
    {
        return in_array($this->attributes['moderation_status'] ?? '', ModerationVerdict::visibleValues(), true) && empty($this->attributes['deleted_at']);
    }

    public function url(string $variant = 'medium'): string
    {
        return site_url('media/' . $this->attributes['uuid'] . '/' . $variant);
    }
}

