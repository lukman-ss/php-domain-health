<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Checks;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Checks\UrlValidityCheck;
use LukmanSs\PhpDomainHealth\Dns\DnsResolver;
use LukmanSs\PhpDomainHealth\Results\CheckStatus;
use PHPUnit\Framework\TestCase;

final class UrlValidityCheckTest extends TestCase
{
    public function test_it_returns_clear_invalid_reason(): void
    {
        $result = (new UrlValidityCheck())->run('ftp://example.com', new CheckContext());

        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('URL is invalid: URL scheme must be http or https.', $result->message());
        self::assertSame('URL scheme must be http or https.', $result->metadata()['reason']);
    }

    public function test_it_can_block_private_targets(): void
    {
        $result = (new UrlValidityCheck())->run('https://127.0.0.1', new CheckContext(options: [
            'block_private_targets' => true,
        ]));

        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('URL target is private or local', $result->message());
    }

    public function test_it_can_block_public_hostnames_that_resolve_to_private_addresses(): void
    {
        $check = new UrlValidityCheck(new UrlValidityFakeDnsResolver([
            DNS_A => [['ip' => '10.0.0.5']],
        ]));

        $result = $check->run('https://internal.example.test', new CheckContext(options: [
            'block_private_targets' => true,
        ]));

        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('private_or_local_target', $result->metadata()['reason']);
    }
}

final class UrlValidityFakeDnsResolver implements DnsResolver
{
    /**
     * @param array<int, list<array<string, mixed>>> $records
     */
    public function __construct(
        private readonly array $records,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function records(string $host, int $type): array
    {
        return $this->records[$type] ?? [];
    }
}
