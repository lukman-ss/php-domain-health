<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Checks;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Checks\DnsCheck;
use LukmanSs\PhpDomainHealth\Dns\DnsResolver;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\CheckStatus;
use PHPUnit\Framework\TestCase;

final class DnsCheckTest extends TestCase
{
    public function test_it_returns_records_for_resolved_domain(): void
    {
        $check = new DnsCheck(new FakeDnsResolver([
            DNS_A => [['ip' => '104.21.10.20']],
            DNS_AAAA => [['ipv6' => '2606:4700:3030::6815:a14']],
            DNS_CNAME => [],
            DNS_NS => [['target' => 'ns1.example.com']],
            DNS_MX => [['target' => 'mail.example.com']],
        ]));

        $results = $check->run('https://example.com', new CheckContext());

        self::assertSame([
            'ok' => 4,
            'info' => 0,
            'warn' => 0,
            'fail' => 0,
        ], $results->summary());
        self::assertSame('A Record: 104.21.10.20', $results->all()[0]->message());
        self::assertSame('AAAA Record: 2606:4700:3030::6815:a14', $results->all()[1]->message());
        self::assertSame('NS Record: ns1.example.com', $results->all()[2]->message());
        self::assertSame('MX Record: mail.example.com', $results->all()[3]->message());
        self::assertSame(['104.21.10.20'], $results->all()[0]->metadata()['records']['a']);
    }

    public function test_only_cname_is_ok(): void
    {
        $check = new DnsCheck(new FakeDnsResolver([
            DNS_A => [],
            DNS_AAAA => [],
            DNS_CNAME => [['target' => 'target.example.com']],
            DNS_NS => [['target' => 'ns1.example.com']],
            DNS_MX => [],
        ]));

        $results = $check->run('https://alias.example.com', new CheckContext());

        self::assertSame(CheckStatus::Ok, $results->all()[0]->status());
        self::assertSame('CNAME Record: target.example.com', $results->all()[0]->message());
    }

    public function test_missing_mx_defaults_to_info(): void
    {
        $check = new DnsCheck(new FakeDnsResolver([
            DNS_A => [['ip' => '104.21.10.20']],
            DNS_NS => [['target' => 'ns1.example.com']],
            DNS_MX => [],
        ]));

        $results = $check->run('https://example.com', new CheckContext());
        $last = $results->all()[$results->count() - 1];

        self::assertSame(CheckStatus::Info, $last->status());
        self::assertSame('MX Record not found', $last->message());
    }

    public function test_empty_mx_target_is_treated_as_missing(): void
    {
        $check = new DnsCheck(new FakeDnsResolver([
            DNS_A => [['ip' => '104.21.10.20']],
            DNS_NS => [['target' => 'ns1.example.com']],
            DNS_MX => [['target' => '']],
        ]));

        $results = $check->run('https://example.com', new CheckContext());
        $last = $results->all()[$results->count() - 1];

        self::assertSame(CheckStatus::Info, $last->status());
        self::assertSame('MX Record not found', $last->message());
        self::assertSame([], $last->metadata()['records']['mx']);
    }

    public function test_missing_mx_can_be_warning_via_context(): void
    {
        $check = new DnsCheck(new FakeDnsResolver([
            DNS_A => [['ip' => '104.21.10.20']],
            DNS_NS => [['target' => 'ns1.example.com']],
            DNS_MX => [],
        ]));

        $results = $check->run('https://example.com', new CheckContext(options: [
            'missing_mx_is_warning' => true,
        ]));
        $last = $results->all()[$results->count() - 1];

        self::assertSame(CheckStatus::Warn, $last->status());
    }

    public function test_missing_dns_records_fail(): void
    {
        $check = new DnsCheck(new FakeDnsResolver([]));

        $result = $check->run('https://missing.example.com', new CheckContext());

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('DNS record not found', $result->message());
    }

    public function test_invalid_url_fails_without_resolving(): void
    {
        $resolver = new FakeDnsResolver([]);
        $check = new DnsCheck($resolver);

        $result = $check->run('https://not a url', new CheckContext());

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('DNS check skipped: URL is invalid', $result->message());
        self::assertSame(0, $resolver->calls);
    }
}

final class FakeDnsResolver implements DnsResolver
{
    public int $calls = 0;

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
        $this->calls++;

        return $this->records[$type] ?? [];
    }
}
