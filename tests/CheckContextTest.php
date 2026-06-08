<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests;

use LukmanSs\PhpDomainHealth\CheckContext;
use PHPUnit\Framework\TestCase;

final class CheckContextTest extends TestCase
{
    public function test_it_stores_url_timeout_options_and_enabled_checks(): void
    {
        $context = new CheckContext(
            url: 'https://example.com',
            timeout: 5,
            options: ['json' => true],
            enabledChecks: ['url_validity'],
        );

        self::assertSame('https://example.com', $context->url());
        self::assertSame(5, $context->timeout());
        self::assertSame(['json' => true], $context->options());
        self::assertTrue($context->option('json'));
        self::assertSame('fallback', $context->option('missing', 'fallback'));
        self::assertSame(['url_validity'], $context->enabledChecks());
        self::assertTrue($context->isCheckEnabled('url_validity'));
        self::assertFalse($context->isCheckEnabled('host_resolution'));
    }

    public function test_empty_enabled_checks_means_every_check_is_enabled(): void
    {
        $context = new CheckContext();

        self::assertTrue($context->isCheckEnabled('url_validity'));
        self::assertTrue($context->isCheckEnabled('host_resolution'));
    }

    public function test_explicit_empty_enabled_checks_disables_every_check(): void
    {
        $context = new CheckContext(options: [
            'checks_configured' => true,
        ]);

        self::assertFalse($context->isCheckEnabled('url_validity'));
        self::assertFalse($context->isCheckEnabled('host_resolution'));
    }
}
