<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests;

use LukmanSs\PhpDomainHealth\DomainHealth;
use PHPUnit\Framework\TestCase;

final class DomainHealthTest extends TestCase
{
    public function test_it_exposes_package_version(): void
    {
        self::assertSame('0.1.0', DomainHealth::version());
    }
}
