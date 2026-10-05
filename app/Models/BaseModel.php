<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Modelo base: timestamps en zona horaria de la app, sin validación implícita
 * (la validación vive en los Services) y campos protegidos por `allowedFields`.
 */
abstract class BaseModel extends Model
{
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $dateFormat       = 'datetime';
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
    protected $deletedField     = 'deleted_at';
    protected $skipValidation   = true;

    /**
     * Inserta o actualiza según exista la clave natural indicada.
     *
     * @param array<string, mixed> $where  Claves que identifican la fila
     * @param array<string, mixed> $values Valores a escribir
     */
    public function upsert(array $where, array $values): bool
    {
        $existing = $this->where($where)->first();

        if ($existing === null) {
            return (bool) $this->insert([...$where, ...$values], false);
        }

        $builder = $this->builder()->where($where);
        $values  = $this->useTimestamps && $this->updatedField !== ''
            ? [...$values, $this->updatedField => date('Y-m-d H:i:s')]
            : $values;

        return (bool) $builder->update($this->castForUpsert($values));
    }

    /**
     * Serializa arrays como JSON para escrituras directas con el query builder.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    protected function castForUpsert(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }

        return $values;
    }
}
