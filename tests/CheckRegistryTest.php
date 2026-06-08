<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\CheckRegistry;
use PHPUnit\Framework\TestCase;

final class CheckRegistryTest extends TestCase
{
    public function test_default_registry_contains_builtin_checks_in_order(): void
    {
        $checks = CheckRegistry::defaults()->all();

        self::assertCount(8, $checks);
        self::assertSame('url_validity', $checks[0]->name());
        self::assertSame('host_resolution', $checks[1]->name());
        self::assertSame('http_status', $checks[2]->name());
        self::assertSame('redirect', $checks[3]->name());
        self::assertSame('dns', $checks[4]->name());
        self::assertSame('ssl_expiry', $checks[5]->name());
        self::assertSame('security_headers', $checks[6]->name());
        self::assertSame('seo', $checks[7]->name());
    }

    public function test_it_filters_enabled_checks(): void
    {
        $registry = CheckRegistry::defaults();
        $context = new CheckContext(enabledChecks: ['host_resolution']);
        $checks = $registry->enabled($context);

        self::assertCount(1, $checks);
        self::assertSame('host_resolution', $checks[0]->name());
    }

    public function test_integrations_are_not_registered_by_default(): void
    {
        $checks = array_map(
            static fn ($check): string => $check->name(),
            CheckRegistry::forContext(new CheckContext())->all(),
        );

        self::assertNotContains('pagespeed', $checks);
        self::assertNotContains('ssllabs', $checks);
        self::assertNotContains('crtsh', $checks);
        self::assertNotContains('cloudflare', $checks);
    }

    public function test_enabled_integrations_are_registered_for_context(): void
    {
        $checks = array_map(
            static fn ($check): string => $check->name(),
            CheckRegistry::forContext(new CheckContext(options: [
                'integrations' => [
                    'pagespeed' => ['enabled' => true],
                    'ssllabs' => ['enabled' => true],
                    'crtsh' => ['enabled' => true],
                    'cloudflare' => ['enabled' => true],
                ],
            ]))->all(),
        );

        self::assertContains('pagespeed', $checks);
        self::assertContains('ssllabs', $checks);
        self::assertContains('crtsh', $checks);
        self::assertContains('cloudflare', $checks);
    }
}
