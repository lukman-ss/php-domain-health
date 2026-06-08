<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth;

use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\ResultCollection;
use Throwable;

final class CheckRunner
{
    public function __construct(
        private readonly CheckRegistry $registry,
    ) {
    }

    public static function defaults(): self
    {
        return new self(CheckRegistry::defaults());
    }

    public function run(string $url, CheckContext $context): ResultCollection
    {
        $results = new ResultCollection();

        foreach ($this->registry->enabled($context) as $check) {
            try {
                $checkResults = $check->run($url, $context);
            } catch (Throwable $error) {
                $results->add(CheckResult::fail('Check failed unexpectedly: ' . $check->name(), [
                    'check' => $check->name(),
                    'exception_class' => $error::class,
                    'error_message' => $error->getMessage(),
                ], $check->name()));

                continue;
            }

            if ($checkResults instanceof CheckResult) {
                $results->add($checkResults);
                continue;
            }

            foreach ($checkResults as $result) {
                $results->add($result);
            }
        }

        return $results;
    }
}
