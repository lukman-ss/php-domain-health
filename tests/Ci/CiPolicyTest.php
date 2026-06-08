<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Ci;

use LukmanSs\PhpDomainHealth\Ci\CiPolicy;
use LukmanSs\PhpDomainHealth\Output\Report;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\ResultCollection;
use PHPUnit\Framework\TestCase;

final class CiPolicyTest extends TestCase
{
    public function test_warn_remains_exit_code_one_without_strict_flags(): void
    {
        $policy = new CiPolicy($this->options());

        self::assertSame(1, $policy->exitCodeFor(new Report(
            'https://example.com',
            10,
            new ResultCollection(CheckResult::warn('Missing header', name: 'Header')),
        )));
    }

    public function test_fail_on_warn_escalates_warning_to_exit_code_two(): void
    {
        $policy = new CiPolicy($this->options(failOnWarn: true));

        self::assertSame(2, $policy->exitCodeFor(new Report(
            'https://example.com',
            10,
            new ResultCollection(CheckResult::warn('Missing header', name: 'Header')),
        )));
    }

    public function test_fail_on_missing_header_escalates_required_header_warning(): void
    {
        $policy = new CiPolicy($this->options(failOnMissingHeader: true));

        self::assertSame(2, $policy->exitCodeFor(new Report(
            'https://example.com',
            10,
            new ResultCollection(CheckResult::warn('Missing Content-Security-Policy', name: 'Content-Security-Policy')),
        )));
    }

    public function test_fail_on_ssl_days_escalates_near_expiry_certificate(): void
    {
        $policy = new CiPolicy($this->options(failOnSslDays: 30));

        self::assertSame(2, $policy->exitCodeFor(new Report(
            'https://example.com',
            10,
            new ResultCollection(CheckResult::ok('SSL expires in 20 days', [
                'days_remaining' => 20,
            ], 'SSL Expiry')),
        )));
    }

    /**
     * @return array{ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null}
     */
    private function options(
        bool $ci = false,
        bool $failOnWarn = false,
        bool $failOnMissingHeader = false,
        ?int $failOnSslDays = null,
    ): array {
        return [
            'ci' => $ci,
            'fail_on_warn' => $failOnWarn,
            'fail_on_missing_header' => $failOnMissingHeader,
            'fail_on_ssl_days' => $failOnSslDays,
        ];
    }
}
