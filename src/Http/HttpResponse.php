<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Http;

final class HttpResponse
{
    /**
     * @param array<string, list<string>> $headers
     * @param list<string> $redirectChain
     */
    public function __construct(
        private readonly string $url,
        private readonly string $effectiveUrl,
        private readonly int $statusCode,
        private readonly array $headers = [],
        private readonly string $body = '',
        private readonly float $responseTimeMs = 0.0,
        private readonly array $redirectChain = [],
    ) {
    }

    public function url(): string
    {
        return $this->url;
    }

    public function effectiveUrl(): string
    {
        return $this->effectiveUrl;
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, list<string>>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * @return list<string>
     */
    public function header(string $name): array
    {
        return $this->headers[strtolower($name)] ?? [];
    }

    public function firstHeader(string $name): ?string
    {
        return $this->header($name)[0] ?? null;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function responseTimeMs(): float
    {
        return $this->responseTimeMs;
    }

    /**
     * @return list<string>
     */
    public function redirectChain(): array
    {
        return $this->redirectChain;
    }
}
