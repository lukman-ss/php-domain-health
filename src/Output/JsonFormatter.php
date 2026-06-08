<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Output;

final class JsonFormatter implements FormatterInterface
{
    public function format(Report $report): string
    {
        return JsonEncoder::encode($report->toArray());
    }
}
