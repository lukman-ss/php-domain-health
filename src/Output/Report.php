<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Output;

use LukmanSs\PhpDomainHealth\Results\CheckStatus;
use LukmanSs\PhpDomainHealth\Results\ResultCollection;

final class Report
{
    public function __construct(
        private readonly string $url,
        private readonly int $timeout,
        private readonly ResultCollection $results,
    ) {
    }

    public function url(): string
    {
        return $this->url;
    }

    public function timeout(): int
    {
        return $this->timeout;
    }

    public function results(): ResultCollection
    {
        return $this->results;
    }

    public function status(): CheckStatus
    {
        return $this->results->status();
    }

    public function exitCode(): int
    {
        return $this->results->exitCode();
    }

    /**
     * @return array{ok: int, info: int, warn: int, fail: int}
     */
    public function summary(): array
    {
        return $this->results->summary();
    }

    /**
     * @return array{url: string, timeout: int, status: string, exit_code: int, summary: array{ok: int, info: int, warn: int, fail: int}, checks: list<array{name: string, status: string, label: string, message: string, metadata: array<string, mixed>}>}
     */
    public function toArray(): array
    {
        return [
            'url' => $this->url,
            'timeout' => $this->timeout,
            'status' => $this->status()->value,
            'exit_code' => $this->exitCode(),
            'summary' => $this->summary(),
            'checks' => $this->results->toArray(),
        ];
    }
}
