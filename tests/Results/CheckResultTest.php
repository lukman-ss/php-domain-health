<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Results;

use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\CheckStatus;
use PHPUnit\Framework\TestCase;

final class CheckResultTest extends TestCase
{
    public function test_it_creates_ok_result_with_message_and_metadata(): void
    {
        $result = CheckResult::ok('HTTP status is 200', [
            'status_code' => 200,
        ], 'HTTP Status');

        self::assertSame(CheckStatus::Ok, $result->status());
        self::assertSame('HTTP status is 200', $result->message());
        self::assertSame(['status_code' => 200], $result->metadata());
        self::assertSame('HTTP Status', $result->name());
    }

    public function test_it_serializes_result_to_array(): void
    {
        $result = CheckResult::warn('SSL expires soon', [
            'days_remaining' => 14,
        ], 'SSL Expiry');

        self::assertSame([
            'name' => 'SSL Expiry',
            'status' => 'warn',
            'label' => 'SSL Expiry',
            'message' => 'SSL expires soon',
            'metadata' => [
                'days_remaining' => 14,
            ],
        ], $result->toArray());
    }
}
