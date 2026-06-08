<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Results;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * @implements IteratorAggregate<int, CheckResult>
 */
final class ResultCollection implements Countable, IteratorAggregate
{
    /**
     * @var list<CheckResult>
     */
    private array $results = [];

    public function __construct(CheckResult ...$results)
    {
        $this->results = array_values($results);
    }

    public function add(CheckResult $result): self
    {
        $this->results[] = $result;

        return $this;
    }

    /**
     * @return list<CheckResult>
     */
    public function all(): array
    {
        return $this->results;
    }

    public function count(): int
    {
        return count($this->results);
    }

    /**
     * @return Traversable<int, CheckResult>
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->results);
    }

    /**
     * @return array{ok: int, info: int, warn: int, fail: int}
     */
    public function summary(): array
    {
        $summary = [
            'ok' => 0,
            'info' => 0,
            'warn' => 0,
            'fail' => 0,
        ];

        foreach ($this->results as $result) {
            $summary[$result->status()->value]++;
        }

        return $summary;
    }

    public function status(): CheckStatus
    {
        $summary = $this->summary();

        if ($summary['fail'] > 0) {
            return CheckStatus::Fail;
        }

        if ($summary['warn'] > 0) {
            return CheckStatus::Warn;
        }

        return CheckStatus::Ok;
    }

    public function exitCode(): int
    {
        return match ($this->status()) {
            CheckStatus::Fail => 2,
            CheckStatus::Warn => 1,
            default => 0,
        };
    }

    /**
     * @return list<array{name: string, status: string, label: string, message: string, metadata: array<string, mixed>}>
     */
    public function toArray(): array
    {
        return array_map(
            static fn (CheckResult $result): array => $result->toArray(),
            $this->results,
        );
    }
}
