<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Cliente HTTP de mentira (reemplaza service('curlrequest')) para probar proveedores externos
 * (login con Google/Facebook) sin red: devuelve respuestas encoladas y guarda las llamadas hechas.
 */
final class FakeHttpClient
{
    /** @var list<array{0: int, 1: string}> */
    private array $queue = [];

    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    public array $calls = [];

    /** @param array<string, mixed>|string $body */
    public function queue(int $status, array|string $body): self
    {
        $this->queue[] = [$status, is_array($body) ? json_encode($body, JSON_UNESCAPED_UNICODE) : $body];

        return $this;
    }

    public function get(string $url, array $options = []): object
    {
        return $this->respond('GET', $url, $options);
    }

    public function post(string $url, array $options = []): object
    {
        return $this->respond('POST', $url, $options);
    }

    public function request(string $method, string $url, array $options = []): object
    {
        return $this->respond(strtoupper($method), $url, $options);
    }

    private function respond(string $method, string $url, array $options): object
    {
        $this->calls[] = ['method' => $method, 'url' => $url, 'options' => $options];
        [$status, $body] = array_shift($this->queue) ?? [500, '{}'];

        return new class ($status, $body) {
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
}
