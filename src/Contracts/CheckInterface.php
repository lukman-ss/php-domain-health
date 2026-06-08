<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Contracts;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\ResultCollection;

interface CheckInterface
{
    public function name(): string;

    public function run(string $url, CheckContext $context): CheckResult|ResultCollection;
}
