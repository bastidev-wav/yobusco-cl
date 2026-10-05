<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `user_profiles`.
 */
class UserProfileModel extends BaseModel
{
    protected $table         = 'user_profiles';
    protected $primaryKey    = 'user_id';
    protected $useAutoIncrement = false;
    protected $useTimestamps = true;

    protected $allowedFields = [
        'user_id',
        'display_name_mode',
        'alias',
        'bio',
        'avatar_media_id',
        'birth_date',
        'website',
        'commune_id',
        'show_phone',
        'show_email',
        'show_commune',
        'show_rating',
        'show_member_since',
        'notify_email_messages',
        'notify_email_quotes',
        'notify_email_matches',
        'notify_email_marketing',
        'preferences',
        'profile_completion',
        'rating_avg',
        'rating_count',
        'deals_completed',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'preferences' => '?json-array',
    ];
}
