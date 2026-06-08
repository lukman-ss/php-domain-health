<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Output;

final class MarkdownFormatter implements FormatterInterface
{
    public function format(Report $report): string
    {
        $summary = $report->summary();
        $lines = [
            '# Domain Health Report',
            '',
            '- URL: `' . $report->url() . '`',
            '- Status: `' . $report->status()->value . '`',
            '- Exit code: `' . (string) $report->exitCode() . '`',
            '- Summary: OK ' . $summary['ok'] . ', INFO ' . $summary['info'] . ', WARN ' . $summary['warn'] . ', FAIL ' . $summary['fail'],
            '',
            '| Check | Status | Message |',
            '| --- | --- | --- |',
        ];

        foreach ($report->results() as $result) {
            $lines[] = '| ' . $this->escape($result->name() !== '' ? $result->name() : 'Check')
                . ' | ' . $result->status()->label()
                . ' | ' . $this->escape($result->message()) . ' |';
        }

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    private function escape(string $value): string
    {
        return str_replace('|', '\\|', $value);
    }
}
