<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Checks;

use DateTimeImmutable;
use DateTimeZone;
use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Contracts\CheckInterface;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\ResultCollection;
use LukmanSs\PhpDomainHealth\Ssl\NativeSslCertificateFetcher;
use LukmanSs\PhpDomainHealth\Ssl\SslCertificate;
use LukmanSs\PhpDomainHealth\Ssl\SslCertificateError;
use LukmanSs\PhpDomainHealth\Ssl\SslCertificateFetcher;
use LukmanSs\PhpDomainHealth\Support\UrlNormalizer;

final class SslExpiryCheck implements CheckInterface
{
    public function __construct(
        private readonly SslCertificateFetcher $fetcher = new NativeSslCertificateFetcher(),
        private readonly ?DateTimeImmutable $now = null,
    ) {
    }

    public function name(): string
    {
        return 'ssl_expiry';
    }

    public function run(string $url, CheckContext $context): CheckResult|ResultCollection
    {
        if (!UrlNormalizer::isValid($url)) {
            return CheckResult::fail('SSL check skipped: URL is invalid', [
                'url' => $url,
                'error_type' => 'invalid_url',
            ], 'SSL');
        }

        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            $metadata = ['url' => $url, 'scheme' => parse_url($url, PHP_URL_SCHEME)];
            $failNonHttps = (bool) $context->option('fail_non_https_ssl', false);

            return $failNonHttps
                ? CheckResult::fail('SSL not available: URL is not HTTPS', $metadata, 'SSL')
                : CheckResult::info('SSL check skipped: URL is not HTTPS', $metadata, 'SSL');
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (!is_string($host) || $host === '') {
            return CheckResult::fail('SSL check failed: host not found', [
                'url' => $url,
                'host' => null,
            ], 'SSL');
        }

        try {
            $certificate = $this->fetcher->fetch($host, $context->timeout());
        } catch (SslCertificateError $error) {
            return CheckResult::fail('SSL certificate not available', [
                'host' => $host,
                'error_message' => $error->getMessage(),
            ], 'SSL');
        }

        $now = $this->now ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $daysRemaining = $certificate->daysRemaining($now);
        $warningDays = (int) $context->option('ssl_expiry_warn_days', 30);
        $metadata = $this->metadata($host, $certificate, $daysRemaining, $warningDays);

        $expiryResult = match (true) {
            $daysRemaining < 0 => CheckResult::fail('SSL expired', $metadata, 'SSL Expiry'),
            $daysRemaining <= $warningDays => CheckResult::warn('SSL expires in ' . $daysRemaining . ' days', $metadata, 'SSL Expiry'),
            default => CheckResult::ok('SSL expires in ' . $daysRemaining . ' days', $metadata, 'SSL Expiry'),
        };

        return new ResultCollection(
            CheckResult::ok('SSL issuer: ' . $certificate->issuer(), $metadata, 'SSL issuer'),
            CheckResult::ok('SSL subject: ' . $certificate->commonName(), $metadata, 'SSL subject'),
            $expiryResult,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function metadata(string $host, SslCertificate $certificate, int $daysRemaining, int $warningDays): array
    {
        return [
            'host' => $host,
            'issuer' => $certificate->issuer(),
            'common_name' => $certificate->commonName(),
            'valid_from' => $certificate->validFrom()->format(DATE_ATOM),
            'valid_to' => $certificate->validTo()->format(DATE_ATOM),
            'days_remaining' => $daysRemaining,
            'warning_days' => $warningDays,
        ];
    }
}
