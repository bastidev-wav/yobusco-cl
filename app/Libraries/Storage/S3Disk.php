<?php

declare(strict_types=1);

namespace App\Libraries\Storage;

use App\Libraries\AwsSigV4;
use Config\Storage;

/**
 * Disco en un bucket S3 o compatible. Habla el protocolo REST de S3 firmado con Signature V4 (PutObject, GetObject,
 * HeadObject, DeleteObject), sin SDK. Probado contra los ejemplos oficiales de firma de S3 (tests/unit/StorageTest).
 *
 * Los archivos viajan enteros por memoria: están limitados por el peso máximo de imagen/adjunto (unos pocos MB).
 */
final class S3Disk implements StorageDisk
{
    private readonly string $scheme;
    /** Host (con puerto si no es el estándar) al que se conecta y que se firma. */
    private readonly string $host;
    /** Prefijo de ruta antes de la clave: «» (host virtual) o «/bucket». */
    private readonly string $basePath;
    private readonly AwsSigV4 $signer;
    private readonly string $prefix;

    public function __construct(private readonly Storage $config)
    {
        if (! self::isConfigured($config)) {
            throw new StorageException('El disco S3 no está configurado: faltan storage.s3Bucket, storage.s3AccessKey o storage.s3SecretKey en .env.');
        }

        $bucket = $config->s3Bucket;

        if ($config->s3Endpoint === '') {
            $this->scheme   = 'https';
            $this->host     = $config->s3PathStyle ? "s3.{$config->s3Region}.amazonaws.com" : "{$bucket}.s3.{$config->s3Region}.amazonaws.com";
            $this->basePath = $config->s3PathStyle ? '/' . $bucket : '';
        } else {
            $parts = parse_url($config->s3Endpoint);
            if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
                throw new StorageException('storage.s3Endpoint no es una URL válida (ejemplo: https://s3.us-west-004.backblazeb2.com).');
            }

            $this->scheme = (string) $parts['scheme'];
            // Con endpoint propio se usa siempre el estilo de ruta (el que funciona en MinIO, R2, B2…).
            $this->host     = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
            $this->basePath = '/' . $bucket;
        }

        $this->prefix = $config->s3Prefix === '' ? '' : trim(str_replace('\\', '/', $config->s3Prefix), '/') . '/';
        $this->signer = new AwsSigV4($config->s3AccessKey, $config->s3SecretKey, $config->s3Region, 's3');
    }

    public static function isConfigured(Storage $config): bool
    {
        return $config->s3Bucket !== '' && $config->s3AccessKey !== '' && $config->s3SecretKey !== '';
    }

    public function name(): string
    {
        return 's3';
    }

    public function put(string $key, string $sourceFile, string $contentType = 'application/octet-stream'): void
    {
        $body = @file_get_contents($sourceFile);
        if ($body === false) {
            throw new StorageException('No se pudo leer el archivo local que se iba a subir.');
        }

        $headers = ['content-type' => $contentType];
        if ($this->config->s3ServerSideEncryption !== '') {
            $headers['x-amz-server-side-encryption'] = $this->config->s3ServerSideEncryption;
        }

        $response = $this->send('PUT', $key, $headers, $body);
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new StorageException('S3 rechazó la subida: ' . $this->describe($response));
        }
    }

    public function get(string $key): ?string
    {
        $response = $this->send('GET', $key);

        if ($response['status'] === 404) {
            return null;
        }
        if ($response['status'] !== 200) {
            throw new StorageException('S3 no entregó el archivo: ' . $this->describe($response));
        }

        return $response['body'];
    }

    public function exists(string $key): bool
    {
        $response = $this->send('HEAD', $key);

        return match (true) {
            $response['status'] === 200 => true,
            $response['status'] === 404 => false,
            default                     => throw new StorageException('S3 no respondió a la consulta del archivo: ' . $this->describe($response)),
        };
    }

    public function delete(string $key): void
    {
        $response = $this->send('DELETE', $key);

        if (! in_array($response['status'], [200, 204, 404], true)) {
            throw new StorageException('S3 no pudo borrar el archivo: ' . $this->describe($response));
        }
    }

    public function withLocalFile(string $key, callable $callback): mixed
    {
        $bytes = $this->get($key);
        if ($bytes === null) {
            return null;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'yb-s3-');
        if ($tmp === false || file_put_contents($tmp, $bytes) === false) {
            throw new StorageException('No se pudo crear la copia temporal del archivo.');
        }

        try {
            return $callback($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{status: int, body: string}
     */
    private function send(string $method, string $key, array $headers = [], string $body = ''): array
    {
        $path = $this->basePath . '/' . $this->prefix . StorageKey::clean($key);

        $headers['x-amz-content-sha256'] = hash('sha256', $body);
        $signed                          = $this->signer->sign($method, $this->host, $path, [], $headers, $body);

        $url = $this->scheme . '://' . $this->host . implode('/', array_map('rawurlencode', explode('/', $path)));

        try {
            $client   = service('curlrequest', ['timeout' => $this->config->timeout, 'http_errors' => false]);
            $response = $client->request($method, $url, ['headers' => $signed] + ($body !== '' ? ['body' => $body] : []));
        } catch (\Throwable $e) {
            throw new StorageException('No se pudo conectar con el almacenamiento S3: ' . $e->getMessage(), 0, $e);
        }

        return ['status' => (int) $response->getStatusCode(), 'body' => (string) $response->getBody()];
    }

    /** @param array{status: int, body: string} $response */
    private function describe(array $response): string
    {
        $code    = preg_match('#<Code>([^<]{1,80})</Code>#', $response['body'], $c) === 1 ? $c[1] : '';
        $message = preg_match('#<Message>([^<]{1,200})</Message>#', $response['body'], $m) === 1 ? $m[1] : '';

        return 'HTTP ' . $response['status'] . ($code !== '' ? " {$code}" : '') . ($message !== '' ? " ({$message})" : '');
    }
}
