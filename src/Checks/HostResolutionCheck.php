<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Checks;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Contracts\CheckInterface;
use LukmanSs\PhpDomainHealth\Dns\DnsResolver;
use LukmanSs\PhpDomainHealth\Dns\NativeDnsResolver;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Support\UrlNormalizer;

final class HostResolutionCheck implements CheckInterface
{
    public function __construct(
        private readonly DnsResolver $resolver = new NativeDnsResolver(),
    ) {
    }

    public function name(): string
    {
        return 'host_resolution';
    }

    public function run(string $url, CheckContext $context): CheckResult
    {
        $host = UrlNormalizer::isValid($url) ? parse_url($url, PHP_URL_HOST) : null;

        if (is_string($host) && $host !== '' && $this->hostResolves($host)) {
            return CheckResult::ok('Host resolved', [
                'host' => $host,
            ], 'Host resolved');
        }

        return CheckResult::fail('Host could not be resolved', [
            'host' => is_string($host) ? $host : null,
        ], 'Host resolved');
    }

    private function hostResolves(string $host): bool
    {
        return $this->resolver->records($host, DNS_A | DNS_AAAA) !== [];
    }
}
