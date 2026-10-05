<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Archivo local presentado como subida, para seeders, comandos y tests (nunca para peticiones HTTP).
 *
 * `UploadedFile::isValid()` exige `is_uploaded_file()`, que solo es verdadero para subidas reales
 * de PHP. Esta clase relaja SOLO esa comprobación; ImageService sigue validando el MIME real,
 * las dimensiones y re-codifica la imagen igual que con una subida de un usuario.
 */
final class LocalUpload extends UploadedFile
{
    public static function fromPath(string $path, ?string $clientName = null, ?string $mime = null): self
    {
        $mime ??= (string) (mime_content_type($path) ?: 'application/octet-stream');

        return new self($path, $clientName ?? basename($path), $mime, (int) filesize($path), UPLOAD_ERR_OK);
    }

    public function isValid(): bool
    {
        return $this->error === UPLOAD_ERR_OK && is_file($this->path);
    }
}
