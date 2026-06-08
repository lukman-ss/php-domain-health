<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Checks;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Contracts\CheckInterface;
use LukmanSs\PhpDomainHealth\Dns\DnsResolver;
use LukmanSs\PhpDomainHealth\Dns\NativeDnsResolver;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\ResultCollection;
use LukmanSs\PhpDomainHealth\Support\UrlNormalizer;

final class DnsCheck implements CheckInterface
{
    public function __construct(
        private readonly DnsResolver $resolver = new NativeDnsResolver(),
    ) {
    }

    public function name(): string
    {
        return 'dns';
    }

    public function run(string $url, CheckContext $context): CheckResult|ResultCollection
    {
        if (!UrlNormalizer::isValid($url)) {
            return CheckResult::fail('DNS check skipped: URL is invalid', [
                'url' => $url,
                'error_type' => 'invalid_url',
            ], 'DNS');
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (!is_string($host) || $host === '') {
            return CheckResult::fail('DNS check failed: host not found', [
                'url' => $url,
                'host' => null,
            ], 'DNS');
        }

        $records = [
            'a' => $this->resolver->records($host, DNS_A),
            'aaaa' => $this->resolver->records($host, DNS_AAAA),
            'cname' => $this->resolver->records($host, DNS_CNAME),
            'ns' => $this->resolver->records($host, DNS_NS),
            'mx' => $this->resolver->records($host, DNS_MX),
        ];

        $metadata = [
            'host' => $host,
            'records' => $this->formatRecords($records),
        ];
        $recordValues = $metadata['records'];

        if ($recordValues['a'] === [] && $recordValues['aaaa'] === [] && $recordValues['cname'] === []) {
            return CheckResult::fail('DNS record not found', $metadata, 'DNS');
        }

        $results = new ResultCollection();

        if ($recordValues['a'] !== []) {
            $results->add(CheckResult::ok('A Record: ' . implode(', ', $recordValues['a']), $metadata, 'A Record'));
        }

        if ($recordValues['aaaa'] !== []) {
            $results->add(CheckResult::ok('AAAA Record: ' . implode(', ', $recordValues['aaaa']), $metadata, 'AAAA Record'));
        }

        if ($recordValues['a'] === [] && $recordValues['aaaa'] === [] && $recordValues['cname'] !== []) {
            $results->add(CheckResult::ok('CNAME Record: ' . implode(', ', $recordValues['cname']), $metadata, 'CNAME Record'));
        } elseif ($recordValues['cname'] !== []) {
            $results->add(CheckResult::info('CNAME Record: ' . implode(', ', $recordValues['cname']), $metadata, 'CNAME Record'));
        }

        if ($recordValues['ns'] !== []) {
            $results->add(CheckResult::ok('NS Record: ' . implode(', ', $recordValues['ns']), $metadata, 'NS Record'));
        } else {
            $results->add(CheckResult::warn('NS Record not found', $metadata, 'NS Record'));
        }

        if ($recordValues['mx'] !== []) {
            $results->add(CheckResult::ok('MX Record: ' . implode(', ', $recordValues['mx']), $metadata, 'MX Record'));
        } else {
            $missingMxIsWarning = (bool) $context->option('missing_mx_is_warning', false);
            $result = $missingMxIsWarning
                ? CheckResult::warn('MX Record not found', $metadata, 'MX Record')
                : CheckResult::info('MX Record not found', $metadata, 'MX Record');

            $results->add($result);
        }

        return $results;
    }

    /**
     * @param array{a: list<array<string, mixed>>, aaaa: list<array<string, mixed>>, cname: list<array<string, mixed>>, ns: list<array<string, mixed>>, mx: list<array<string, mixed>>} $records
     * @return array<string, list<string>>
     */
    private function formatRecords(array $records): array
    {
        return [
            'a' => $this->recordValues($records['a'], 'ip'),
            'aaaa' => $this->recordValues($records['aaaa'], 'ipv6'),
            'cname' => $this->recordValues($records['cname'], 'target'),
            'ns' => $this->recordValues($records['ns'], 'target'),
            'mx' => $this->recordValues($records['mx'], 'target'),
        ];
    }

    /**
     * @param list<array<string, mixed>> $records
     * @return list<string>
     */
    private function recordValues(array $records, string $key): array
    {
        $values = [];

        foreach ($records as $record) {
            if (isset($record[$key]) && is_scalar($record[$key]) && (string) $record[$key] !== '') {
                $values[] = (string) $record[$key];
            }
        }

        return array_values(array_unique($values));
    }
}
