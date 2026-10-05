<?php

declare(strict_types=1);

namespace App\Libraries\Storage;

/**
 * Disco en una carpeta del servidor (`writable/uploads`, fuera de `public/`). Es el predeterminado.
 */
final class LocalDisk implements StorageDisk
{
    private readonly string $root;

    public function __construct(?string $root = null)
    {
        $this->root = rtrim($root ?? WRITEPATH . 'uploads', '/\\') . DIRECTORY_SEPARATOR;
    }

    public function name(): string
    {
        return 'local';
    }

    public function put(string $key, string $sourceFile, string $contentType = 'application/octet-stream'): void
    {
        $path = $this->path($key);
        $dir  = dirname($path);

        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new StorageException('No se pudo crear la carpeta de almacenamiento.');
        }

        // Se escribe a un archivo temporal y se renombra: nadie lee jamás un archivo a medio escribir.
        $partial = $path . '.' . bin2hex(random_bytes(4)) . '.part';
        if (! @copy($sourceFile, $partial) || ! @rename($partial, $path)) {
            @unlink($partial);

            throw new StorageException('No se pudo guardar el archivo en el disco local.');
        }
    }

    public function get(string $key): ?string
    {
        $path = $this->path($key);
        if (! is_file($path)) {
            return null;
        }

        $bytes = @file_get_contents($path);
        if ($bytes === false) {
            throw new StorageException('No se pudo leer el archivo del disco local.');
        }

        return $bytes;
    }

    public function exists(string $key): bool
    {
        return is_file($this->path($key));
    }

    public function delete(string $key): void
    {
        $path = $this->path($key);
        if (is_file($path) && ! @unlink($path)) {
            throw new StorageException('No se pudo borrar el archivo del disco local.');
        }
    }

    public function withLocalFile(string $key, callable $callback): mixed
    {
        $path = $this->path($key);

        return is_file($path) ? $callback($path) : null;
    }

    /** Ruta absoluta de una clave; rechaza todo lo que intente salir de la carpeta. */
    private function path(string $key): string
    {
        return $this->root . str_replace('/', DIRECTORY_SEPARATOR, StorageKey::clean($key));
    }
}
