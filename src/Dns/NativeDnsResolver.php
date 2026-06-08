<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Dns;

final class NativeDnsResolver implements DnsResolver
{
    /**
     * @return list<array<string, mixed>>
     */
    public function records(string $host, int $type): array
    {
        $records = dns_get_record($host, $type);

        if ($records === false) {
            return [];
        }

        return array_values($records);
    }
}
