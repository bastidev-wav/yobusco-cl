<?php

declare(strict_types=1);

namespace App\Libraries\Storage;

/** Validación de las claves (rutas relativas) que se entregan a un disco. */
final class StorageKey
{
    /**
     * @throws StorageException si la clave está vacía, es absoluta, contiene «..» o caracteres de control/barra invertida
     */
    public static function clean(string $key): string
    {
        $key = str_replace('\\', '/', $key);

        if ($key === '' || str_starts_with($key, '/') || preg_match('/[\x00-\x1f\x7f]/', $key) === 1 || preg_match('#(^|/)\.\.?(/|$)#', $key) === 1 || str_contains($key, '//')) {
            throw new StorageException('Clave de almacenamiento no válida.');
        }

        return $key;
    }
}
