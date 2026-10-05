<?php

declare(strict_types=1);

namespace App\Database;

use CodeIgniter\Database\Migration;

/**
 * Migración base de YoBusco: ofrece el helper `make()` y un `down()` genérico
 * que elimina, en orden inverso, las tablas declaradas en `tableList()`.
 */
abstract class YoMigration extends Migration
{
    /**
     * @param callable(Blueprint): void $definition
     */
    protected function make(string $table, callable $definition): void
    {
        $blueprint = new Blueprint();
        $definition($blueprint);
        $blueprint->create($this->forge, $table);
    }

    public function down(): void
    {
        $this->db->disableForeignKeyChecks();

        foreach (array_reverse($this->tableList()) as $table) {
            $this->forge->dropTable($table, true);
        }

        $this->db->enableForeignKeyChecks();
    }

    /**
     * Tablas que gestiona la migración, en orden de creación.
     *
     * @return list<string>
     */
    abstract protected function tableList(): array;
}
