<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Disco S3 (o compatible: Cloudflare R2, Backblaze B2, DigitalOcean Spaces, Wasabi, MinIO…).
 *
 * Qué disco recibe las subidas NUEVAS se decide con `platform.storageDisk` (`local` o `s3`); cada archivo recuerda en
 * qué disco quedó (`media_assets.disk`), así que se puede migrar sin cortes (php spark app:storage-migrate).
 *
 * Las credenciales van SOLO en `.env` (storage.s3AccessKey / storage.s3SecretKey). El bucket debe ser PRIVADO (con
 * «bloquear acceso público» activo): todo se sirve a través de la aplicación, que valida los permisos. Ver docs/OPERACION.md §10.
 */
class Storage extends BaseConfig
{
    /** Vacío = Amazon S3. Otro proveedor: `https://<cuenta>.r2.cloudflarestorage.com`, `https://s3.us-west-004.backblazeb2.com`, `http://minio:9000`… */
    public string $s3Endpoint = '';
    /** Región del bucket (en Cloudflare R2 se usa `auto`). */
    public string $s3Region = 'us-east-1';
    public string $s3Bucket = '';
    public string $s3AccessKey = '';
    public string $s3SecretKey = '';
    /** Carpeta dentro del bucket (útil para compartir un bucket entre ambientes), p. ej. `produccion/`. */
    public string $s3Prefix = '';
    /**
     * Estilo de URL. false = `https://bucket.endpoint/clave` (Amazon S3); true = `https://endpoint/bucket/clave`.
     * Con un endpoint propio (MinIO, R2…) se usa el estilo de ruta aunque no se indique.
     */
    public bool $s3PathStyle = false;
    /** `AES256` activa el cifrado en reposo del lado del servidor en S3 (algunos proveedores ya cifran siempre y no lo aceptan). */
    public string $s3ServerSideEncryption = '';
    /** Segundos máximos por petición al almacenamiento. */
    public int $timeout = 30;
}
