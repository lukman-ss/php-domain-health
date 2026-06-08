<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Results;

use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\CheckStatus;
use LukmanSs\PhpDomainHealth\Results\ResultCollection;
use PHPUnit\Framework\TestCase;

final class ResultCollectionTest extends TestCase
{
    public function test_it_counts_summary_by_status(): void
    {
        $results = new ResultCollection(
            CheckResult::ok('URL is valid'),
            CheckResult::info('MX record skipped'),
            CheckResult::warn('Missing CSP'),
            CheckResult::fail('HTTP status is 500'),
        );

        self::assertSame([
            'ok' => 1,
            'info' => 1,
            'warn' => 1,
            'fail' => 1,
        ], $results->summary());
    }

    public function test_fail_status_maps_to_exit_code_two(): void
    {
        $results = new ResultCollection(
            CheckResult::ok('URL is valid'),
            CheckResult::fail('Host could not be resolved'),
        );

        self::assertSame(CheckStatus::Fail, $results->status());
        self::assertSame(2, $results->exitCode());
    }

    public function test_warn_status_maps_to_exit_code_one(): void
    {
        $results = new ResultCollection(
            CheckResult::ok('URL is valid'),
            CheckResult::warn('Missing security header'),
        );

        self::assertSame(CheckStatus::Warn, $results->status());
        self::assertSame(1, $results->exitCode());
    }

    public function test_info_only_does_not_change_success_exit_code(): void
    {
        $results = new ResultCollection(
            CheckResult::ok('URL is valid'),
            CheckResult::info('MX record not checked'),
        );

        self::assertSame(CheckStatus::Ok, $results->status());
        self::assertSame(0, $results->exitCode());
    }
}
