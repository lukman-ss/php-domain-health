<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Support;

use LukmanSs\PhpDomainHealth\Support\UrlNormalizer;
use PHPUnit\Framework\TestCase;

final class UrlNormalizerTest extends TestCase
{
    public function test_it_normalizes_bare_domain_to_https_url(): void
    {
        self::assertSame('https://example.com', UrlNormalizer::normalize('example.com'));
    }

    public function test_it_keeps_existing_http_scheme(): void
    {
        self::assertSame('http://example.com', UrlNormalizer::normalize('http://example.com'));
    }

    public function test_it_validates_http_and_https_urls(): void
    {
        self::assertTrue(UrlNormalizer::isValid('https://example.com'));
        self::assertTrue(UrlNormalizer::isValid('http://example.com/path'));
        self::assertFalse(UrlNormalizer::isValid('ftp://example.com'));
        self::assertFalse(UrlNormalizer::isValid('https://bad url.test'));
    }

    public function test_it_normalizes_idn_domain_to_punycode(): void
    {
        self::assertSame('https://xn--bcher-kva.example/path?x=1', UrlNormalizer::normalize('bücher.example/path?x=1'));
    }

    public function test_it_accepts_ipv4_and_ipv6_hosts(): void
    {
        self::assertTrue(UrlNormalizer::isValid('https://127.0.0.1'));
        self::assertTrue(UrlNormalizer::isValid('https://[::1]/health'));
    }

    public function test_it_preserves_path_query_and_fragment(): void
    {
        self::assertSame(
            'https://example.com/path/to/page?x=1#top',
            UrlNormalizer::normalize('example.com/path/to/page?x=1#top'),
        );
    }

    public function test_it_returns_clear_invalid_reason(): void
    {
        self::assertSame('URL scheme must be http or https.', UrlNormalizer::invalidReason('ftp://example.com'));
        self::assertSame('URL must not be empty or contain whitespace.', UrlNormalizer::invalidReason('https://bad url.test'));
    }

    public function test_it_detects_private_or_local_targets(): void
    {
        self::assertTrue(UrlNormalizer::isPrivateOrLocalTarget('https://localhost'));
        self::assertTrue(UrlNormalizer::isPrivateOrLocalTarget('https://127.0.0.1'));
        self::assertTrue(UrlNormalizer::isPrivateOrLocalTarget('https://[::1]'));
        self::assertTrue(UrlNormalizer::isPrivateOrLocalTarget('https://10.0.0.1'));
        self::assertFalse(UrlNormalizer::isPrivateOrLocalTarget('https://93.184.216.34'));
    }
}
