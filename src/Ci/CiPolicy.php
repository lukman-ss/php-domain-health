<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Ci;

use LukmanSs\PhpDomainHealth\Output\Report;
use LukmanSs\PhpDomainHealth\Results\CheckStatus;

final class CiPolicy
{
    /**
     * @param array{ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null} $options
     */
    public function __construct(
        private readonly array $options,
    ) {
    }

    public function exitCodeFor(Report $report): int
    {
        $exitCode = $report->exitCode();

        if ($exitCode === 2) {
            return 2;
        }

        if ($this->options['fail_on_warn'] && $report->status() === CheckStatus::Warn) {
            return 2;
        }

        if ($this->options['fail_on_missing_header'] && $this->hasMissingRequiredHeader($report)) {
            return 2;
        }

        if ($this->options['fail_on_ssl_days'] !== null && $this->hasSslExpiringWithin($report, $this->options['fail_on_ssl_days'])) {
            return 2;
        }

        return $exitCode;
    }

    private function hasMissingRequiredHeader(Report $report): bool
    {
        $requiredHeaders = [
            'Strict-Transport-Security',
            'Content-Security-Policy',
            'X-Frame-Options',
            'X-Content-Type-Options',
        ];

        foreach ($report->results() as $result) {
            if (
                in_array($result->name(), $requiredHeaders, true)
                && $result->status() === CheckStatus::Warn
                && str_starts_with($result->message(), 'Missing ')
            ) {
                return true;
            }
        }

        return false;
    }

    private function hasSslExpiringWithin(Report $report, int $days): bool
    {
        foreach ($report->results() as $result) {
            if ($result->name() !== 'SSL Expiry') {
                continue;
            }

            $daysRemaining = $result->metadata()['days_remaining'] ?? null;

            if (is_int($daysRemaining) && $daysRemaining <= $days) {
                return true;
            }
        }

        return false;
    }
}
