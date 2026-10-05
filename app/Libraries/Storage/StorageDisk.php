<?php

declare(strict_types=1);

namespace App\Libraries\Storage;

/**
 * Un lugar donde viven los archivos subidos (imágenes, adjuntos, PDF tributarios). Las «claves» son rutas relativas
 * con barras (`originals/2026/10/<uuid>.jpg`); la base de datos guarda la clave y el nombre del disco.
 *
 * Todas las operaciones lanzan StorageException si el disco falla (red, credenciales, permisos): así quien llama
 * distingue «el archivo no existe» (null / false) de «el almacenamiento no responde» (reintentar más tarde).
 */
interface StorageDisk
{
    /** Nombre con el que se guarda en media_assets.disk (`local`, `s3`). */
    public function name(): string;

    /** Guarda el contenido de un archivo local bajo la clave (reemplaza lo que hubiera). */
    public function put(string $key, string $sourceFile, string $contentType = 'application/octet-stream'): void;

    /** Contenido del archivo, o null si no existe. */
    public function get(string $key): ?string;

    public function exists(string $key): bool;

    /** Borra el archivo. Si ya no existía no es un error. */
    public function delete(string $key): void;

    /**
     * Ejecuta $callback con la ruta de una copia local legible del archivo (los antivirus y los proveedores de
     * moderación trabajan con archivos del disco). En un disco remoto la copia es temporal y se borra al terminar.
     * Devuelve lo que devuelva $callback, o null si el archivo no existe.
     *
     * @template T
     *
     * @param callable(string): T $callback
     *
     * @return T|null
     */
    public function withLocalFile(string $key, callable $callback): mixed;
}
