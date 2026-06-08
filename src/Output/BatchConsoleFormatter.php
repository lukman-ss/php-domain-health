<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Output;

final class BatchConsoleFormatter
{
    public function formatStart(int $current, int $total, string $url): string
    {
        return sprintf('[%d/%d] Scanning %s...', $current, $total, $url) . PHP_EOL;
    }

    /**
     * @param list<Report> $reports
     */
    public function formatSummary(array $reports): string
    {
        $rows = [
            ['URL', 'Status', 'OK', 'INFO', 'WARN', 'FAIL'],
        ];
        $totals = [
            'ok' => 0,
            'info' => 0,
            'warn' => 0,
            'fail' => 0,
        ];

        foreach ($reports as $report) {
            $summary = $report->summary();
            $totals['ok'] += $summary['ok'];
            $totals['info'] += $summary['info'];
            $totals['warn'] += $summary['warn'];
            $totals['fail'] += $summary['fail'];

            $rows[] = [
                $report->url(),
                strtoupper($report->status()->value),
                (string) $summary['ok'],
                (string) $summary['info'],
                (string) $summary['warn'],
                (string) $summary['fail'],
            ];
        }

        return $this->table($rows)
            . PHP_EOL
            . sprintf(
                'Final Summary: URLs %d | OK %d | INFO %d | WARN %d | FAIL %d',
                count($reports),
                $totals['ok'],
                $totals['info'],
                $totals['warn'],
                $totals['fail'],
            )
            . PHP_EOL;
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

        $border = '+';

        foreach ($widths as $width) {
            $border .= str_repeat('-', $width + 2) . '+';
        }

        $lines = [$border];

        foreach ($rows as $rowIndex => $row) {
            $cells = [];

            foreach ($row as $index => $value) {
                $cells[] = ' ' . str_pad($value, $widths[$index]) . ' ';
            }

            $lines[] = '|' . implode('|', $cells) . '|';

            if ($rowIndex === 0) {
                $lines[] = $border;
            }
        }

        $lines[] = $border;

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }
}
