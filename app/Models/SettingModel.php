<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla `settings`.
 */
class SettingModel extends BaseModel
{
    protected $table         = 'settings';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'section',
        'setting_key',
        'value',
        'type',
        'label',
        'description',
        'is_public',
        'updated_by',
    ];
}
