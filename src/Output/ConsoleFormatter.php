<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Output;

use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\CheckStatus;

final class ConsoleFormatter implements FormatterInterface
{
    public function __construct(
        private readonly bool $useColor = true,
    ) {
    }

    public function format(Report $report): string
    {
        $lines = [
            'Domain Health Report: ' . $report->url(),
            '',
        ];

        foreach ($report->results() as $result) {
            $lines[] = $this->formatStatus($result->status()) . ' ' . $result->message();
        }

        $summary = $report->summary();
        $lines[] = '';
        $lines[] = sprintf(
            'Summary: OK %d | INFO %d | WARN %d | FAIL %d',
            $summary['ok'],
            $summary['info'],
            $summary['warn'],
            $summary['fail'],
        );

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    public function formatTable(Report $report): string
    {
        $rows = [
            ['Check', 'Status', 'Message'],
        ];

        foreach ($report->results() as $result) {
            $rows[] = [
                $result->name() !== '' ? $result->name() : 'Check',
                $result->status()->label(),
                $result->message(),
            ];
        }

        return $this->table($rows);
    }

    private function formatStatus(CheckStatus $status): string
    {
        $label = '[' . $status->label() . ']';

        if (!$this->useColor) {
            return $label;
        }

        return match ($status) {
            CheckStatus::Ok => "\033[32m{$label}\033[0m",
            CheckStatus::Info => "\033[36m{$label}\033[0m",
            CheckStatus::Warn => "\033[33m{$label}\033[0m",
            CheckStatus::Fail => "\033[31m{$label}\033[0m",
        };
    }

    /**
     * @param non-empty-list<list<string>> $rows
     */
    private function table(array $rows): string
    {
        $widths = [];

        foreach ($rows as $row) {
            foreach ($row as $index => $value) {
                $widths[$index] = max($widths[$index] ?? 0, strlen($value));
            }
        }

        $lines = [];

        foreach ($rows as $rowIndex => $row) {
            $cells = [];

            foreach ($row as $index => $value) {
                $cells[] = ' ' . str_pad($value, $widths[$index]) . ' ';
            }

            $lines[] = '|' . implode('|', $cells) . '|';

            if ($rowIndex === 0) {
                $separator = array_map(static fn (int $width): string => str_repeat('-', $width + 2), $widths);
                $lines[] = '|' . implode('|', $separator) . '|';
            }
        }

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }
}
