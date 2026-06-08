<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Checks;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Contracts\CheckInterface;
use LukmanSs\PhpDomainHealth\Dns\DnsResolver;
use LukmanSs\PhpDomainHealth\Dns\NativeDnsResolver;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Support\UrlNormalizer;

final class UrlValidityCheck implements CheckInterface
{
    public function __construct(
        private readonly DnsResolver $resolver = new NativeDnsResolver(),
    ) {
    }

    public function name(): string
    {
        return 'url_validity';
    }

    public function run(string $url, CheckContext $context): CheckResult
    {
        $reason = UrlNormalizer::invalidReason($url);

        if ($reason !== null) {
            return CheckResult::fail('URL is invalid: ' . $reason, [
                'url' => $url,
                'reason' => $reason,
            ], 'URL is valid');
        }

        if ((bool) $context->option('block_private_targets', false) && $this->isPrivateOrLocalTarget($url)) {
            return CheckResult::fail('URL target is private or local', [
                'url' => $url,
                'reason' => 'private_or_local_target',
            ], 'URL is valid');
        }

        return CheckResult::ok('URL is valid', [
            'url' => $url,
        ], 'URL is valid');
    }

    private function isPrivateOrLocalTarget(string $url): bool
    {
        if (UrlNormalizer::isPrivateOrLocalTarget($url)) {
            return true;
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (!is_string($host) || $host === '') {
            return false;
        }

        foreach ([DNS_A => 'ip', DNS_AAAA => 'ipv6'] as $type => $key) {
            foreach ($this->resolver->records($host, $type) as $record) {
                if (isset($record[$key]) && is_string($record[$key]) && UrlNormalizer::isPrivateOrLocalAddress($record[$key])) {
                    return true;
                }
            }
        }

        return false;
    }
}
