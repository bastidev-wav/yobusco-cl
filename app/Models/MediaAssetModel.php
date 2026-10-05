<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `media_assets`.
 */
class MediaAssetModel extends BaseModel
{
    protected $table         = 'media_assets';
    protected $returnType    = \App\Entities\MediaAsset::class;
    protected $useSoftDeletes = true;
    protected $useTimestamps = true;
    protected $updatedField  = '';

    protected $allowedFields = [
        'uuid',
        'owner_user_id',
        'kind',
        'context',
        'original_name',
        'mime',
        'extension',
        'bytes',
        'width',
        'height',
        'sha256',
        'phash',
        'disk',
        'original_path',
        'large_path',
        'medium_path',
        'thumb_path',
        'variant_format',
        'moderation_status',
        'moderation_score',
        'moderation_flags',
        'moderated_at',
        'moderated_by',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'moderation_flags' => '?json-array',
    ];
}
