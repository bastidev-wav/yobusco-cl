<?php

declare(strict_types=1);

namespace App\Database;

use CodeIgniter\Database\Forge;

/**
 * Constructor mínimo de tablas sobre CodeIgniter\Database\Forge.
 *
 * Reduce la verbosidad de las migraciones manteniendo CI4 Forge como motor
 * (portable entre MySQL 8 y MariaDB).
 */
final class Blueprint
{
    /** @var array<string, array<string, mixed>> */
    private array $fields = [];

    /** @var list<array{0: list<string>, 1: bool}> */
    private array $keys = [];

    /** @var list<string> */
    private array $primary = [];

    /** @var list<array{0: string, 1: string, 2: string, 3: string}> */
    private array $foreign = [];

    /** @var list<string> */
    private array $fulltext = [];

    public function id(string $name = 'id'): self
    {
        $this->fields[$name] = ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true];
        $this->primary = [$name];

        return $this;
    }

    public function uuid(string $name = 'uuid'): self
    {
        $this->fields[$name] = ['type' => 'CHAR', 'constraint' => 36];
        $this->keys[]        = [[$name], true];

        return $this;
    }

    /** Columna BIGINT UNSIGNED con (opcional) clave foránea. */
    public function foreignId(string $name, ?string $table = null, bool $null = false, string $onDelete = 'CASCADE', string $refColumn = 'id'): self
    {
        $this->fields[$name] = ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => $null];
        if ($table !== null) {
            $this->foreign[] = [$name, $table, $refColumn, $onDelete];
        } else {
            $this->keys[] = [[$name], false];
        }

        return $this;
    }

    public function string(string $name, int $length = 255, bool $null = false, mixed $default = null): self
    {
        return $this->add($name, ['type' => 'VARCHAR', 'constraint' => $length], $null, $default);
    }

    public function char(string $name, int $length, bool $null = false, mixed $default = null): self
    {
        return $this->add($name, ['type' => 'CHAR', 'constraint' => $length], $null, $default);
    }

    public function text(string $name, bool $null = true): self
    {
        return $this->add($name, ['type' => 'TEXT'], $null);
    }

    public function mediumText(string $name, bool $null = true): self
    {
        return $this->add($name, ['type' => 'MEDIUMTEXT'], $null);
    }

    public function json(string $name, bool $null = true): self
    {
        return $this->add($name, ['type' => 'JSON'], $null);
    }

    public function int(string $name, bool $unsigned = true, bool $null = false, mixed $default = null): self
    {
        return $this->add($name, ['type' => 'INT', 'constraint' => 11, 'unsigned' => $unsigned], $null, $default);
    }

    public function bigInt(string $name, bool $unsigned = true, bool $null = false, mixed $default = null): self
    {
        return $this->add($name, ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => $unsigned], $null, $default);
    }

    public function smallInt(string $name, bool $unsigned = true, bool $null = false, mixed $default = null): self
    {
        return $this->add($name, ['type' => 'SMALLINT', 'constraint' => 6, 'unsigned' => $unsigned], $null, $default);
    }

    public function tinyInt(string $name, bool $unsigned = true, bool $null = false, mixed $default = null): self
    {
        return $this->add($name, ['type' => 'TINYINT', 'constraint' => 4, 'unsigned' => $unsigned], $null, $default);
    }

    public function bool(string $name, int $default = 0): self
    {
        return $this->add($name, ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true], false, $default);
    }

    public function decimal(string $name, int $precision = 14, int $scale = 2, bool $null = true, mixed $default = null): self
    {
        return $this->add($name, ['type' => 'DECIMAL', 'constraint' => "{$precision},{$scale}"], $null, $default);
    }

    /** @param list<string> $values */
    public function enum(string $name, array $values, ?string $default = null, bool $null = false): self
    {
        return $this->add($name, ['type' => 'ENUM', 'constraint' => $values], $null, $default ?? ($null ? null : $values[0]));
    }

    public function date(string $name, bool $null = true): self
    {
        return $this->add($name, ['type' => 'DATE'], $null);
    }

    public function dateTime(string $name, bool $null = true): self
    {
        return $this->add($name, ['type' => 'DATETIME'], $null);
    }

    public function timestamps(): self
    {
        $this->dateTime('created_at');
        $this->dateTime('updated_at');

        return $this;
    }

    public function softDeletes(): self
    {
        return $this->dateTime('deleted_at');
    }

    public function index(string ...$columns): self
    {
        $this->keys[] = [array_values($columns), false];

        return $this;
    }

    public function unique(string ...$columns): self
    {
        $this->keys[] = [array_values($columns), true];

        return $this;
    }

    public function primary(string ...$columns): self
    {
        $this->primary = array_values($columns);

        return $this;
    }

    public function fulltext(string ...$columns): self
    {
        $this->fulltext[] = implode(',', $columns);

        return $this;
    }

    public function foreign(string $column, string $table, string $onDelete = 'CASCADE', string $refColumn = 'id'): self
    {
        $this->foreign[] = [$column, $table, $refColumn, $onDelete];

        return $this;
    }

    /**
     * Crea la tabla en la base de datos.
     */
    public function create(Forge $forge, string $table): void
    {
        $forge->addField($this->fields);

        if ($this->primary !== []) {
            $forge->addKey($this->primary, true);
        }

        foreach ($this->keys as [$cols, $unique]) {
            $unique ? $forge->addUniqueKey($cols) : $forge->addKey($cols);
        }

        foreach ($this->foreign as [$col, $refTable, $refCol, $onDelete]) {
            $forge->addForeignKey($col, $refTable, $refCol, 'CASCADE', $onDelete);
        }

        $forge->createTable($table, true, [
            'ENGINE'        => 'InnoDB',
            'CHARACTER SET' => 'utf8mb4',
            'COLLATE'       => 'utf8mb4_unicode_ci',
        ]);

        foreach ($this->fulltext as $i => $cols) {
            $name = 'ft_' . $table . '_' . ($i + 1);
            $forge->getConnection()->query("ALTER TABLE `{$forge->getConnection()->getPrefix()}{$table}` ADD FULLTEXT `{$name}` ({$cols})");
        }
    }

    /**
     * @param array<string, mixed> $definition
     */
    private function add(string $name, array $definition, bool $null, mixed $default = null): self
    {
        $definition['null'] = $null;
        if ($default !== null) {
            $definition['default'] = $default;
        }
        $this->fields[$name] = $definition;

        return $this;
    }
}
