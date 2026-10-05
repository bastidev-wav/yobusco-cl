<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Tabla ai_usage: usos del asistente con IA (conteos, no contenido).
 */
class AiUsageModel extends BaseModel
{
    protected $table         = 'ai_usage';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'user_id',
        'feature',
        'model',
        'input_tokens',
        'output_tokens',
        'status',
        'created_at',
    ];
}
