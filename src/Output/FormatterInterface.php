<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Output;

interface FormatterInterface
{
    public function format(Report $report): string;
}
