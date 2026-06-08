<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\CheckRegistry;
use LukmanSs\PhpDomainHealth\CheckRunner;
use LukmanSs\PhpDomainHealth\Contracts\CheckInterface;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\CheckStatus;
use LukmanSs\PhpDomainHealth\Results\ResultCollection;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CheckRunnerTest extends TestCase
{
    public function test_it_runs_enabled_checks_and_aggregates_results(): void
    {
        $runner = new CheckRunner(new CheckRegistry(
            new FakeCheck('first', CheckResult::ok('First passed')),
            new FakeCheck('second', CheckResult::warn('Second warning')),
        ));

        $results = $runner->run('https://example.com', new CheckContext());

        self::assertSame(2, $results->count());
        self::assertSame([
            'ok' => 1,
            'info' => 0,
            'warn' => 1,
            'fail' => 0,
        ], $results->summary());
    }

    public function test_it_flattens_result_collections_from_a_check(): void
    {
        $runner = new CheckRunner(new CheckRegistry(
            new FakeCheck('compound', new ResultCollection(
                CheckResult::ok('First passed'),
                CheckResult::info('Second info'),
            )),
        ));

        $results = $runner->run('https://example.com', new CheckContext());

        self::assertSame(2, $results->count());
        self::assertSame([
            'ok' => 1,
            'info' => 1,
            'warn' => 0,
            'fail' => 0,
        ], $results->summary());
    }

    public function test_it_continues_after_a_failed_check(): void
    {
        $runner = new CheckRunner(new CheckRegistry(
            new FakeCheck('first', CheckResult::fail('First failed')),
            new FakeCheck('second', CheckResult::ok('Second still ran')),
        ));

        $results = $runner->run('https://example.com', new CheckContext());

        self::assertSame(2, $results->count());
        self::assertSame([
            'ok' => 1,
            'info' => 0,
            'warn' => 0,
            'fail' => 1,
        ], $results->summary());
    }

    public function test_it_continues_after_a_check_throws_exception(): void
    {
        $runner = new CheckRunner(new CheckRegistry(
            new ThrowingCheck('first'),
            new FakeCheck('second', CheckResult::ok('Second still ran')),
        ));

        $results = $runner->run('https://example.com', new CheckContext());

        self::assertSame(2, $results->count());
        self::assertSame(CheckStatus::Fail, $results->all()[0]->status());
        self::assertSame('Check failed unexpectedly: first', $results->all()[0]->message());
        self::assertSame(RuntimeException::class, $results->all()[0]->metadata()['exception_class']);
        self::assertSame('Broken check', $results->all()[0]->metadata()['error_message']);
        self::assertSame(CheckStatus::Ok, $results->all()[1]->status());
        self::assertSame('Second still ran', $results->all()[1]->message());
    }

    public function test_it_skips_disabled_checks(): void
    {
        $runner = new CheckRunner(new CheckRegistry(
            new FakeCheck('first', CheckResult::ok('First passed')),
            new FakeCheck('second', CheckResult::ok('Second passed')),
        ));

        $results = $runner->run('https://example.com', new CheckContext(enabledChecks: ['second']));

        self::assertSame(1, $results->count());
        self::assertSame('Second passed', $results->all()[0]->message());
    }
}

final class FakeCheck implements CheckInterface
{
    public function __construct(
        private readonly string $name,
        private readonly CheckResult|ResultCollection $result,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function run(string $url, CheckContext $context): CheckResult|ResultCollection
    {
        return $this->result;
    }
}

final class ThrowingCheck implements CheckInterface
{
    public function __construct(
        private readonly string $name,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function run(string $url, CheckContext $context): CheckResult|ResultCollection
    {
        throw new RuntimeException('Broken check');
    }
}
