<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Output;

use LukmanSs\PhpDomainHealth\Output\BatchConsoleFormatter;
use LukmanSs\PhpDomainHealth\Output\Report;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\ResultCollection;
use PHPUnit\Framework\TestCase;

final class BatchConsoleFormatterTest extends TestCase
{
    public function test_it_renders_progress_line(): void
    {
        self::assertSame(
            '[2/3] Scanning https://example.com...' . PHP_EOL,
            (new BatchConsoleFormatter())->formatStart(2, 3, 'https://example.com'),
        );
    }

    public function test_it_renders_table_and_final_summary(): void
    {
        $output = (new BatchConsoleFormatter())->formatSummary([
            new Report('https://ok.test', 10, new ResultCollection(CheckResult::ok('OK'))),
            new Report('https://warn.test', 10, new ResultCollection(CheckResult::warn('Warn'))),
            new Report('https://fail.test', 10, new ResultCollection(CheckResult::fail('Fail'))),
        ]);

        self::assertStringContainsString('| URL               | Status | OK | INFO | WARN | FAIL |', $output);
        self::assertStringContainsString('| https://ok.test   | OK     | 1  | 0    | 0    | 0    |', $output);
        self::assertStringContainsString('| https://warn.test | WARN   | 0  | 0    | 1    | 0    |', $output);
        self::assertStringContainsString('| https://fail.test | FAIL   | 0  | 0    | 0    | 1    |', $output);
        self::assertStringContainsString('Final Summary: URLs 3 | OK 1 | INFO 0 | WARN 1 | FAIL 1', $output);
    }
}
