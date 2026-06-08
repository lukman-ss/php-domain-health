<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Output;

use LukmanSs\PhpDomainHealth\Output\ConsoleFormatter;
use LukmanSs\PhpDomainHealth\Output\JsonFormatter;
use LukmanSs\PhpDomainHealth\Output\MarkdownFormatter;
use LukmanSs\PhpDomainHealth\Output\Report;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\ResultCollection;
use PHPUnit\Framework\TestCase;

final class FormatterTest extends TestCase
{
    public function test_console_formatter_renders_details_and_summary_without_color(): void
    {
        $output = (new ConsoleFormatter(useColor: false))->format($this->report());

        self::assertStringContainsString('Domain Health Report: https://example.com', $output);
        self::assertStringContainsString('[OK] URL is valid', $output);
        self::assertStringContainsString('[WARN] Missing Content-Security-Policy', $output);
        self::assertStringContainsString('Summary: OK 1 | INFO 1 | WARN 1 | FAIL 0', $output);
    }

    public function test_console_formatter_can_render_table(): void
    {
        $output = (new ConsoleFormatter(useColor: false))->formatTable($this->report());

        self::assertStringContainsString('| Check           | Status | Message                         |', $output);
        self::assertStringContainsString('| Security Header | WARN   | Missing Content-Security-Policy |', $output);
    }

    public function test_json_formatter_renders_stable_schema(): void
    {
        $output = (new JsonFormatter())->format($this->report());
        $payload = json_decode($output, true);

        self::assertSame('https://example.com', $payload['url']);
        self::assertSame(5, $payload['timeout']);
        self::assertSame('warn', $payload['status']);
        self::assertSame(1, $payload['exit_code']);
        self::assertSame([
            'ok' => 1,
            'info' => 1,
            'warn' => 1,
            'fail' => 0,
        ], $payload['summary']);
        self::assertCount(3, $payload['checks']);
    }

    public function test_json_formatter_substitutes_invalid_utf8(): void
    {
        $output = (new JsonFormatter())->format(new Report('https://example.com', 5, new ResultCollection(
            CheckResult::ok("Invalid \xB1 text", [
                'raw' => "Invalid \xB1 metadata",
            ], 'Encoding'),
        )));
        $payload = json_decode($output, true);

        self::assertIsArray($payload);
        self::assertSame('Encoding', $payload['checks'][0]['name']);
        self::assertStringContainsString('Invalid', $payload['checks'][0]['message']);
        self::assertStringContainsString('Invalid', $payload['checks'][0]['metadata']['raw']);
    }

    public function test_markdown_formatter_renders_report_table(): void
    {
        $output = (new MarkdownFormatter())->format($this->report());

        self::assertStringContainsString('# Domain Health Report', $output);
        self::assertStringContainsString('- URL: `https://example.com`', $output);
        self::assertStringContainsString('| Check | Status | Message |', $output);
        self::assertStringContainsString('| Security Header | WARN | Missing Content-Security-Policy |', $output);
    }

    private function report(): Report
    {
        return new Report('https://example.com', 5, new ResultCollection(
            CheckResult::ok('URL is valid', name: 'URL'),
            CheckResult::info('MX Record not found', name: 'MX Record'),
            CheckResult::warn('Missing Content-Security-Policy', name: 'Security Header'),
        ));
    }
}
