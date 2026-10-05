<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Libraries\AwsSigV4;

/**
 * Un S3 de mentira (reemplaza service('curlrequest')): guarda los objetos en memoria y, como el S3 real, rechaza
 * (403) toda petición cuya firma Signature V4 o cuyo hash del contenido no coincidan. Así los tests comprueban que
 * ImageService y S3Disk firman bien lo que realmente envían (ruta codificada, cabeceras, cuerpo).
 */
final class FakeS3Client
{
    /** @var array<string, array{body: string, type: string, headers: array<string, string>}> ruta decodificada («/bucket/clave») => objeto */
    public array $objects = [];

    /** @var list<array{method: string, url: string, status: int}> */
    public array $calls = [];

    /** Si no es null, las próximas peticiones responden con este estado (simula una caída o un permiso denegado). */
    public ?int $failWith = null;

    /** Si es true, las peticiones lanzan una excepción de red. */
    public bool $unreachable = false;

    public function __construct(private readonly string $accessKey = 'AKIATESTKEY', private readonly string $secretKey = 'secreto-de-prueba', private readonly string $region = 'us-east-1')
    {
    }

    public function request(string $method, string $url, array $options = []): object
    {
        if ($this->unreachable) {
            throw new \RuntimeException('Connection refused');
        }

        $method = strtoupper($method);
        $parts  = parse_url($url);
        $path   = rawurldecode((string) ($parts['path'] ?? '/'));
        $body   = (string) ($options['body'] ?? '');
        $sent   = array_change_key_case((array) ($options['headers'] ?? []), CASE_LOWER);

        [$status, $payload] = $this->handle($method, $path, $parts, $sent, $body);
        $this->calls[]      = ['method' => $method, 'url' => $url, 'status' => $status];

        return new class ($status, $payload) {
            public function __construct(private readonly int $status, private readonly string $body)
            {
            }

            public function getStatusCode(): int
            {
                return $this->status;
            }

            public function getBody(): string
            {
                return $this->body;
            }
        };
    }

    /** @return list<string> claves («/bucket/…») de los objetos guardados */
    public function keys(): array
    {
        return array_keys($this->objects);
    }

    /**
     * @param array<string, mixed>  $parts
     * @param array<string, string> $sent
     *
     * @return array{0: int, 1: string}
     */
    private function handle(string $method, string $path, array $parts, array $sent, string $body): array
    {
        if ($this->failWith !== null) {
            return [$this->failWith, $this->error($this->failWith === 403 ? 'AccessDenied' : 'ServiceUnavailable', 'Falla simulada')];
        }

        if (! $this->validSignature($method, $parts, $path, $sent, $body)) {
            return [403, $this->error('SignatureDoesNotMatch', 'La firma no coincide')];
        }

        switch ($method) {
            case 'PUT':
                $this->objects[$path] = ['body' => $body, 'type' => $sent['content-type'] ?? '', 'headers' => $sent];

                return [200, ''];

            case 'GET':
                return isset($this->objects[$path]) ? [200, $this->objects[$path]['body']] : [404, $this->error('NoSuchKey', 'No existe')];

            case 'HEAD':
                return [isset($this->objects[$path]) ? 200 : 404, ''];

            case 'DELETE':
                unset($this->objects[$path]);

                return [204, ''];
        }

        return [405, $this->error('MethodNotAllowed', 'Método no permitido')];
    }

    /** @param array<string, string> $sent */
    private function validSignature(string $method, array $parts, string $path, array $sent, string $body): bool
    {
        if (($sent['x-amz-content-sha256'] ?? '') !== hash('sha256', $body)) {
            return false;
        }

        $date = \DateTimeImmutable::createFromFormat('Ymd\THis\Z', (string) ($sent['x-amz-date'] ?? ''), new \DateTimeZone('UTC'));
        if ($date === false || ! str_contains((string) ($sent['authorization'] ?? ''), "Credential={$this->accessKey}/")) {
            return false;
        }

        // Se vuelve a firmar lo recibido (sin las cabeceras que agrega el firmante) y debe resultar la misma firma.
        $host    = (string) $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $headers = array_diff_key($sent, ['host' => 1, 'x-amz-date' => 1, 'authorization' => 1]);
        $again   = (new AwsSigV4($this->accessKey, $this->secretKey, $this->region, 's3'))->sign($method, $host, $path, [], $headers, $body, $date->getTimestamp());

        return hash_equals($again['authorization'], (string) $sent['authorization']) && ($sent['host'] ?? '') === $host;
    }

    private function error(string $code, string $message): string
    {
        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?><Error><Code>{$code}</Code><Message>{$message}</Message></Error>";
    }
}
