<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLogModel;
use Throwable;

/**
 * Registro de auditoría de acciones críticas (login, cambios de contraseña/RUT/email,
 * accesos administrativos, moderación, pagos...). Los valores sensibles se enmascaran.
 */
class AuditService
{
    /** Claves cuyo valor jamás debe guardarse en claro. */
    private const SENSITIVE = ['password', 'password_hash', 'token', 'secret', 'rut', 'rut_enc', 'card', 'code', 'validator'];

    /**
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     * @param array<string, mixed> $meta
     */
    public function log(
        string $action,
        ?string $entityType = null,
        ?int $entityId = null,
        array $old = [],
        array $new = [],
        array $meta = [],
        ?int $actorId = null,
    ): void {
        try {
            $actor = null;
            if ($actorId === null) {
                $actor   = service('auth')->user();
                $actorId = $actor?->id;
            }

            model(AuditLogModel::class)->insert([
                'actor_id'    => $actorId,
                'actor_role'  => $actor?->roleCode() ?? ($meta['actor_role'] ?? null),
                'action'      => $action,
                'entity_type' => $entityType,
                'entity_id'   => $entityId,
                'ip'          => client_ip(),
                'user_agent'  => client_user_agent(),
                'old_values'  => $old === [] ? null : $this->scrub($old),
                'new_values'  => $new === [] ? null : $this->scrub($new),
                'metadata'    => $meta === [] ? null : $this->scrub($meta),
            ]);
        } catch (Throwable $e) {
            // La auditoría nunca debe romper la operación principal, pero sí dejar rastro.
            log_message('error', 'Audit failure [' . $action . ']: ' . $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function scrub(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->scrub($value);

                continue;
            }

            foreach (self::SENSITIVE as $needle) {
                if (is_string($key) && str_contains(strtolower($key), $needle)) {
                    $data[$key] = '[protegido]';

                    break;
                }
            }
        }

        return $data;
    }
}
