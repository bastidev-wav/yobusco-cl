<?php

declare(strict_types=1);

namespace App\Services;

use Throwable;

/**
 * Permisos por rol (tablas roles / permissions / role_permissions) con caché.
 */
class PermissionService
{
    /** @var array<int, list<string>> */
    private array $memo = [];

    /** @var array<string, int>|null */
    private ?array $roleIds = null;

    /**
     * @return list<string>
     */
    public function forRole(int $roleId): array
    {
        if (isset($this->memo[$roleId])) {
            return $this->memo[$roleId];
        }

        $key = 'yb_role_perms_' . $roleId;

        try {
            $cached = cache($key);
        } catch (Throwable) {
            $cached = null;
        }

        if (is_array($cached)) {
            return $this->memo[$roleId] = $cached;
        }

        $rows = db_connect()->table('role_permissions rp')
            ->select('p.code')->join('permissions p', 'p.id = rp.permission_id')
            ->where('rp.role_id', $roleId)->get()->getResultArray();

        $codes = array_column($rows, 'code');

        try {
            cache()->save($key, $codes, 300);
        } catch (Throwable) {
        }

        return $this->memo[$roleId] = $codes;
    }

    public function roleHas(int $roleId, string $permission): bool
    {
        return in_array($permission, $this->forRole($roleId), true);
    }

    public function roleId(string $code): int
    {
        if ($this->roleIds === null) {
            $rows          = db_connect()->table('roles')->select('id, code')->get()->getResultArray();
            $this->roleIds = array_map('intval', array_column($rows, 'id', 'code'));
        }

        if (! isset($this->roleIds[$code])) {
            throw new \RuntimeException("Rol inexistente: {$code}. ¿Ejecutaste los seeders?");
        }

        return $this->roleIds[$code];
    }

    /** Nivel jerárquico de un rol (para evitar escalamiento de privilegios). */
    public function roleLevel(int $roleId): int
    {
        $row = db_connect()->table('roles')->select('level')->where('id', $roleId)->get()->getRowArray();

        return (int) ($row['level'] ?? 0);
    }

    public function flush(): void
    {
        $this->memo    = [];
        $this->roleIds = null;

        try {
            foreach (db_connect()->table('roles')->select('id')->get()->getResultArray() as $row) {
                cache()->delete('yb_role_perms_' . $row['id']);
            }
        } catch (Throwable) {
        }
    }
}
