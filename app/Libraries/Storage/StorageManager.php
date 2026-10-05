<?php

declare(strict_types=1);

namespace App\Libraries\Storage;

use Config\Platform;
use Config\Storage;

/**
 * Entrega el disco por su nombre. `default()` es donde se guardan las subidas nuevas (platform.storageDisk); los
 * archivos ya guardados se leen del disco que anota su fila en media_assets.disk.
 */
final class StorageManager
{
    public function __construct(private readonly ?string $localRoot = null)
    {
    }

    /** @throws StorageException si el nombre no existe o el disco no está configurado */
    public function disk(string $name): StorageDisk
    {
        return match ($name) {
            'local' => new LocalDisk($this->localRoot),
            's3'    => new S3Disk(config(Storage::class)),
            default => throw new StorageException("Disco de almacenamiento desconocido: «{$name}» (usa local o s3)."),
        };
    }

    /** Disco de las subidas nuevas. */
    public function default(): StorageDisk
    {
        return $this->disk((string) config(Platform::class)->storageDisk);
    }

    /** @return list<string> */
    public static function names(): array
    {
        return ['local', 's3'];
    }
}
