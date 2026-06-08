<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Dns;

interface DnsResolver
{
    /**
     * @return list<array<string, mixed>>
     */
    public function records(string $host, int $type): array;
}
