<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Checks;

use DateTimeImmutable;
use DateTimeZone;
use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Checks\SslExpiryCheck;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\CheckStatus;
use LukmanSs\PhpDomainHealth\Ssl\SslCertificate;
use LukmanSs\PhpDomainHealth\Ssl\SslCertificateError;
use LukmanSs\PhpDomainHealth\Ssl\SslCertificateFetcher;
use PHPUnit\Framework\TestCase;

final class SslExpiryCheckTest extends TestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-06-08 00:00:00', new DateTimeZone('UTC'));
    }

    public function test_it_returns_ok_when_certificate_is_valid_for_more_than_warning_days(): void
    {
        $check = new SslExpiryCheck(new FakeSslCertificateFetcher($this->certificate('+60 days')), $this->now);

        $results = $check->run('https://example.com', new CheckContext());

        self::assertSame([
            'ok' => 3,
            'info' => 0,
            'warn' => 0,
            'fail' => 0,
        ], $results->summary());
        self::assertSame('SSL issuer: Let\'s Encrypt', $results->all()[0]->message());
        self::assertSame('SSL subject: example.com', $results->all()[1]->message());
        self::assertSame('SSL expires in 60 days', $results->all()[2]->message());
        self::assertSame(60, $results->all()[2]->metadata()['days_remaining']);
    }

    public function test_it_warns_when_certificate_is_nearly_expired(): void
    {
        $check = new SslExpiryCheck(new FakeSslCertificateFetcher($this->certificate('+24 days')), $this->now);

        $results = $check->run('https://example.com', new CheckContext());

        self::assertSame(CheckStatus::Warn, $results->all()[2]->status());
        self::assertSame('SSL expires in 24 days', $results->all()[2]->message());
    }

    public function test_it_uses_warning_threshold_from_context(): void
    {
        $check = new SslExpiryCheck(new FakeSslCertificateFetcher($this->certificate('+45 days')), $this->now);

        $results = $check->run('https://example.com', new CheckContext(options: [
            'ssl_expiry_warn_days' => 60,
        ]));

        self::assertSame(CheckStatus::Warn, $results->all()[2]->status());
        self::assertSame(60, $results->all()[2]->metadata()['warning_days']);
    }

    public function test_it_fails_when_certificate_is_expired(): void
    {
        $check = new SslExpiryCheck(new FakeSslCertificateFetcher($this->certificate('-2 days')), $this->now);

        $results = $check->run('https://example.com', new CheckContext());

        self::assertSame(CheckStatus::Fail, $results->all()[2]->status());
        self::assertSame('SSL expired', $results->all()[2]->message());
    }

    public function test_non_https_url_is_info_by_default(): void
    {
        $fetcher = new FakeSslCertificateFetcher($this->certificate('+60 days'));
        $check = new SslExpiryCheck($fetcher, $this->now);

        $result = $check->run('http://example.com', new CheckContext());

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Info, $result->status());
        self::assertSame('SSL check skipped: URL is not HTTPS', $result->message());
        self::assertSame(0, $fetcher->calls);
    }

    public function test_non_https_url_can_fail_via_context(): void
    {
        $check = new SslExpiryCheck(new FakeSslCertificateFetcher($this->certificate('+60 days')), $this->now);

        $result = $check->run('http://example.com', new CheckContext(options: [
            'fail_non_https_ssl' => true,
        ]));

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('SSL not available: URL is not HTTPS', $result->message());
    }

    public function test_it_fails_when_certificate_is_unavailable(): void
    {
        $check = new SslExpiryCheck(new FakeSslCertificateFetcher(new SslCertificateError('Connection failed')), $this->now);

        $result = $check->run('https://example.com', new CheckContext());

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('SSL certificate not available', $result->message());
        self::assertSame('Connection failed', $result->metadata()['error_message']);
    }

    public function test_invalid_url_fails_without_fetching_certificate(): void
    {
        $fetcher = new FakeSslCertificateFetcher($this->certificate('+60 days'));
        $check = new SslExpiryCheck($fetcher, $this->now);

        $result = $check->run('https://not a url', new CheckContext());

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('SSL check skipped: URL is invalid', $result->message());
        self::assertSame(0, $fetcher->calls);
    }

    private function certificate(string $validToModifier): SslCertificate
    {
        return new SslCertificate(
            issuer: 'Let\'s Encrypt',
            commonName: 'example.com',
            validFrom: $this->now->modify('-30 days'),
            validTo: $this->now->modify($validToModifier),
        );
    }
}

final class FakeSslCertificateFetcher implements SslCertificateFetcher
{
    public int $calls = 0;

    public function __construct(
        private readonly SslCertificate|SslCertificateError $certificate,
    ) {
    }

    public function fetch(string $host, int $timeout = 10): SslCertificate
    {
        $this->calls++;

        if ($this->certificate instanceof SslCertificateError) {
            throw $this->certificate;
        }

        return $this->certificate;
    }
}
