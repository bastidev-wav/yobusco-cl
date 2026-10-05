<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Firma de peticiones de AWS con Signature Version 4 (HMAC-SHA256), sin dependencias.
 * Verificada contra el ejemplo oficial de la documentación de AWS (ver tests/unit/ImageProvidersTest).
 *
 * Referencia: https://docs.aws.amazon.com/IAM/latest/UserGuide/reference_sigv-create-signed-request.html
 */
final class AwsSigV4
{
    public function __construct(
        private readonly string $accessKeyId,
        private readonly string $secretAccessKey,
        private readonly string $region,
        private readonly string $service,
        private readonly ?string $sessionToken = null,
    ) {
    }

    /**
     * Cabeceras que hay que enviar (incluida Authorization) para firmar una petición.
     *
     * @param array<string, string> $headers   cabeceras que también se firman (p. ej. content-type, x-amz-target)
     * @param array<string, string> $query     parámetros de la URL
     * @param int|null              $timestamp instante de la firma (solo tests); por defecto, ahora
     *
     * @return array<string, string> todas las cabeceras (originales + host, x-amz-date, [x-amz-security-token], Authorization)
     */
    public function sign(string $method, string $host, string $path, array $query, array $headers, string $body, ?int $timestamp = null): array
    {
        $timestamp ??= time();
        $amzDate     = gmdate('Ymd\THis\Z', $timestamp);
        $date        = gmdate('Ymd', $timestamp);

        $headers = array_change_key_case($headers, CASE_LOWER) + ['host' => $host, 'x-amz-date' => $amzDate];
        if ($this->sessionToken !== null && $this->sessionToken !== '') {
            $headers['x-amz-security-token'] = $this->sessionToken;
        }
        ksort($headers);

        $canonicalHeaders = '';
        foreach ($headers as $name => $value) {
            $canonicalHeaders .= $name . ':' . trim((string) preg_replace('/\s+/', ' ', (string) $value)) . "\n";
        }
        $signedHeaders = implode(';', array_keys($headers));

        $canonicalRequest = implode("\n", [
            strtoupper($method),
            $this->canonicalPath($path),
            $this->canonicalQuery($query),
            $canonicalHeaders,
            $signedHeaders,
            hash('sha256', $body),
        ]);

        $scope        = "{$date}/{$this->region}/{$this->service}/aws4_request";
        $stringToSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $canonicalRequest)]);

        $key = hash_hmac('sha256', 'aws4_request', hash_hmac('sha256', $this->service, hash_hmac('sha256', $this->region, hash_hmac('sha256', $date, 'AWS4' . $this->secretAccessKey, true), true), true), true);

        $headers['authorization'] = "AWS4-HMAC-SHA256 Credential={$this->accessKeyId}/{$scope}, SignedHeaders={$signedHeaders}, Signature=" . hash_hmac('sha256', $stringToSign, $key);

        return $headers;
    }

    private function canonicalPath(string $path): string
    {
        if ($path === '' || $path === '/') {
            return '/';
        }

        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    /** @param array<string, string> $query */
    private function canonicalQuery(array $query): string
    {
        $pairs = [];
        foreach ($query as $name => $value) {
            $pairs[rawurlencode((string) $name)] = rawurlencode((string) $value);
        }
        ksort($pairs);

        $out = [];
        foreach ($pairs as $name => $value) {
            $out[] = $name . '=' . $value;
        }

        return implode('&', $out);
    }
}
