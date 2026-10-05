<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\SettingDefinitions;
use App\Models\SettingModel;
use Throwable;

/**
 * Configuración editable desde Administración, con caché y valores por defecto
 * tipados (SettingDefinitions). Nunca almacena secretos: esos van en `.env`.
 */
class SettingsService
{
    private const CACHE_KEY = 'yb_settings_all';

    /** @var array<string, mixed>|null */
    private ?array $loaded = null;

    public function __construct(private readonly ?SettingModel $model = null)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        if (array_key_exists($key, $all)) {
            return $all[$key];
        }

        $definition = SettingDefinitions::all()[$key] ?? null;

        return $definition['default'] ?? $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        return (bool) $this->get($key, $default);
    }

    public function int(string $key, int $default = 0): int
    {
        return (int) $this->get($key, $default);
    }

    /**
     * @return array<string, mixed> clave => valor ya tipado
     */
    public function all(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        $cached = null;
        try {
            $cached = cache(self::CACHE_KEY);
        } catch (Throwable) {
        }

        if (is_array($cached)) {
            return $this->loaded = $cached;
        }

        $values = [];
        try {
            foreach ($this->model()->findAll() as $row) {
                $values[$row['setting_key']] = $this->cast($row['type'], $row['value']);
            }
        } catch (Throwable) {
            // BD no disponible/migrada todavía: se usan los valores por defecto.
            return $this->loaded = [];
        }

        try {
            cache()->save(self::CACHE_KEY, $values, 300);
        } catch (Throwable) {
        }

        return $this->loaded = $values;
    }

    /**
     * @return array<string, mixed> solo las claves marcadas como públicas
     */
    public function publicValues(): array
    {
        $out = [];
        foreach (SettingDefinitions::all() as $key => $def) {
            if ($def['public'] ?? false) {
                $out[$key] = $this->get($key);
            }
        }

        return $out;
    }

    public function set(string $key, mixed $value, ?int $userId = null): void
    {
        $definition = SettingDefinitions::all()[$key] ?? null;
        if ($definition === null) {
            throw new \InvalidArgumentException("Configuración desconocida: {$key}");
        }

        $stored = match ($definition['type']) {
            'bool'  => $value ? '1' : '0',
            'json'  => is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE),
            default => (string) $value,
        };

        $row = $this->model()->where('setting_key', $key)->first();

        if ($row === null) {
            $this->model()->insert([
                'section' => $definition['section'], 'setting_key' => $key, 'value' => $stored,
                'type' => $definition['type'], 'label' => $definition['label'],
                'description' => $definition['description'] ?? null,
                'is_public' => ($definition['public'] ?? false) ? 1 : 0, 'updated_by' => $userId,
            ]);
        } else {
            $this->model()->update($row['id'], ['value' => $stored, 'updated_by' => $userId]);
        }

        $this->flush();
    }

    /**
     * @param array<string, mixed> $values
     */
    public function setMany(array $values, ?int $userId = null): void
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value, $userId);
        }
    }

    public function flush(): void
    {
        $this->loaded = null;

        try {
            cache()->delete(self::CACHE_KEY);
        } catch (Throwable) {
        }
    }

    private function cast(string $type, ?string $raw): mixed
    {
        return match ($type) {
            'bool'  => in_array($raw, ['1', 'true', 'on', 'yes'], true),
            'int'   => (int) $raw,
            'json'  => $raw === null || $raw === '' ? [] : (json_decode($raw, true) ?? []),
            default => $raw ?? '',
        };
    }

    private function model(): SettingModel
    {
        return $this->model ?? model(SettingModel::class);
    }
}
