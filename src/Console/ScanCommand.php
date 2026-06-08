<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Console;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\CheckRegistry;
use LukmanSs\PhpDomainHealth\CheckRunner;
use LukmanSs\PhpDomainHealth\Ci\CiPolicy;
use LukmanSs\PhpDomainHealth\Config\ConfigError;
use LukmanSs\PhpDomainHealth\Config\ConfigLoader;
use LukmanSs\PhpDomainHealth\Config\ConfigTarget;
use LukmanSs\PhpDomainHealth\Config\DomainHealthConfig;
use LukmanSs\PhpDomainHealth\Output\BatchConsoleFormatter;
use LukmanSs\PhpDomainHealth\Output\ConsoleFormatter;
use LukmanSs\PhpDomainHealth\Output\JsonFormatter;
use LukmanSs\PhpDomainHealth\Output\JsonEncoder;
use LukmanSs\PhpDomainHealth\Output\MarkdownFormatter;
use LukmanSs\PhpDomainHealth\Output\Report;
use LukmanSs\PhpDomainHealth\Support\UrlNormalizer;

final class ScanCommand
{
    /**
     * @param resource $stdout
     * @param resource $stderr
     */
    public function __construct(
        private mixed $stdout,
        private mixed $stderr,
    ) {
    }

    /**
     * @param list<string> $arguments
     */
    public function run(array $arguments): int
    {
        $parsed = $this->parseArguments($arguments);

        if ($parsed['error'] !== null) {
            $this->write($this->stderr, $parsed['error'] . PHP_EOL);

            return 2;
        }

        if ($parsed['output'] !== null && !$this->canWriteOutput($parsed['output'])) {
            $this->write($this->stderr, 'Output path is not writable: ' . $parsed['output'] . PHP_EOL);

            return 2;
        }

        try {
            $config = $this->configFrom($parsed);
        } catch (ConfigError $error) {
            $this->write($this->stderr, $error->getMessage() . PHP_EOL);

            return 2;
        }

        $reports = [];
        $exitCode = 0;
        $consoleFormatter = new BatchConsoleFormatter();
        $showProgress = !$parsed['json'] && !$parsed['markdown'] && $parsed['output'] === null;
        $total = count($config->targets());
        $ciPolicy = new CiPolicy($this->ciOptions($parsed));

        foreach ($config->targets() as $index => $target) {
            $url = UrlNormalizer::normalize($target->url());

            if ($showProgress) {
                $this->write($this->stdout, $consoleFormatter->formatStart($index + 1, $total, $url));
            }

            $timeout = $target->timeout() ?? $config->timeout();
            $context = new CheckContext(
                url: $url,
                timeout: $timeout,
                options: $this->contextOptions($config->options(), $parsed),
                enabledChecks: $config->enabledChecks(),
            );
            $results = (new CheckRunner(CheckRegistry::forContext($context)))->run($url, $context);
            $report = new Report($url, $timeout, $results);
            $reports[] = $report;
            $exitCode = max($exitCode, $ciPolicy->exitCodeFor($report));
        }

        $output = $this->formatReports($reports, $parsed);

        if ($parsed['output'] !== null) {
            file_put_contents($parsed['output'], $output);

            return $exitCode;
        }

        $this->write($this->stdout, $output);

        return $exitCode;
    }

    /**
     * @param list<Report> $reports
     * @param array{config: string, targets: list<string>, json: bool, markdown: bool, output: string|null, no_color: bool, ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null, block_private_targets: bool, timeout: int, checks: list<string>, error: string|null} $parsed
     */
    private function formatReports(array $reports, array $parsed): string
    {
        if ($parsed['json']) {
            return JsonEncoder::encode(array_map(
                static fn (Report $report): array => $report->toArray(),
                $reports,
            ));
        }

        if ($parsed['markdown']) {
            return implode(PHP_EOL, array_map(
                static fn (Report $report): string => trim((new MarkdownFormatter())->format($report)),
                $reports,
            )) . PHP_EOL;
        }

        return (new BatchConsoleFormatter())->formatSummary($reports);
    }

    /**
     * @param list<string> $arguments
     * @return array{config: string, targets: list<string>, json: bool, markdown: bool, output: string|null, no_color: bool, ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null, block_private_targets: bool, timeout: int, checks: list<string>, error: string|null}
     */
    private function parseArguments(array $arguments): array
    {
        $parsed = [
            'config' => '',
            'targets' => [],
            'json' => false,
            'markdown' => false,
            'output' => null,
            'no_color' => false,
            'ci' => false,
            'fail_on_warn' => false,
            'fail_on_missing_header' => false,
            'fail_on_ssl_days' => null,
            'block_private_targets' => false,
            'timeout' => 10,
            'checks' => [],
            'error' => null,
        ];

        for ($index = 0; $index < count($arguments); $index++) {
            $argument = $arguments[$index];

            if ($argument === '--json') {
                $parsed['json'] = true;
                continue;
            }

            if ($argument === '--markdown') {
                $parsed['markdown'] = true;
                continue;
            }

            if ($argument === '--no-color') {
                $parsed['no_color'] = true;
                continue;
            }

            if ($argument === '--ci') {
                $parsed['ci'] = true;
                $parsed['no_color'] = true;
                continue;
            }

            if ($argument === '--fail-on-warn') {
                $parsed['fail_on_warn'] = true;
                continue;
            }

            if ($argument === '--fail-on-missing-header') {
                $parsed['fail_on_missing_header'] = true;
                continue;
            }

            if ($argument === '--block-private-targets') {
                $parsed['block_private_targets'] = true;
                continue;
            }

            if ($argument === '--fail-on-ssl-days') {
                $index++;
                $value = $arguments[$index] ?? null;

                if ($value === null || trim($value) === '') {
                    $parsed['error'] = 'Missing value for --fail-on-ssl-days.';

                    return $parsed;
                }

                $parsed['fail_on_ssl_days'] = $this->parsePositiveInteger($value, '--fail-on-ssl-days', $parsed);
                continue;
            }

            if (str_starts_with($argument, '--fail-on-ssl-days=')) {
                $parsed['fail_on_ssl_days'] = $this->parsePositiveInteger(substr($argument, 19), '--fail-on-ssl-days', $parsed);
                continue;
            }

            if ($argument === '--config') {
                $index++;
                $value = $arguments[$index] ?? null;

                if ($value === null || trim($value) === '') {
                    $parsed['error'] = 'Missing value for --config.';

                    return $parsed;
                }

                $parsed['config'] = $value;
                continue;
            }

            if (str_starts_with($argument, '--config=')) {
                $value = substr($argument, 9);

                if (trim($value) === '') {
                    $parsed['error'] = 'Missing value for --config.';

                    return $parsed;
                }

                $parsed['config'] = $value;
                continue;
            }

            if ($argument === '--timeout') {
                $index++;
                $value = $arguments[$index] ?? null;

                if ($value === null || trim($value) === '') {
                    $parsed['error'] = 'Missing value for --timeout.';

                    return $parsed;
                }

                $parsed['timeout'] = $this->parseTimeout($value, $parsed);
                continue;
            }

            if (str_starts_with($argument, '--timeout=')) {
                $parsed['timeout'] = $this->parseTimeout(substr($argument, 10), $parsed);
                continue;
            }

            if ($argument === '--checks') {
                $index++;
                $value = $arguments[$index] ?? null;

                if ($value === null || trim($value) === '') {
                    $parsed['error'] = 'Missing value for --checks.';

                    return $parsed;
                }

                $parsed['checks'] = $this->parseChecks($value, $parsed);
                continue;
            }

            if (str_starts_with($argument, '--checks=')) {
                $parsed['checks'] = $this->parseChecks(substr($argument, 9), $parsed);
                continue;
            }

            if ($argument === '--output') {
                $index++;
                $value = $arguments[$index] ?? null;

                if ($value === null || trim($value) === '') {
                    $parsed['error'] = 'Missing value for --output.';

                    return $parsed;
                }

                $parsed['output'] = $value;
                continue;
            }

            if (str_starts_with($argument, '--output=')) {
                $value = substr($argument, 9);

                if (trim($value) === '') {
                    $parsed['error'] = 'Missing value for --output.';

                    return $parsed;
                }

                $parsed['output'] = $value;
                continue;
            }

            if (str_starts_with($argument, '-')) {
                $parsed['error'] = 'Unknown option: ' . $argument;

                return $parsed;
            }

            $parsed['targets'][] = $argument;
        }

        if ($parsed['config'] === '' && $parsed['targets'] === []) {
            $parsed['error'] = 'Missing scan target. Usage: domain-health scan <url-or-domain>... or domain-health scan --config=domain-health.php';
        }

        if ($parsed['config'] !== '' && $parsed['targets'] !== []) {
            $parsed['error'] = 'Choose either scan targets or --config, not both.';
        }

        if ($parsed['json'] && $parsed['markdown']) {
            $parsed['error'] = 'Choose only one output format: --json or --markdown.';
        }

        return $parsed;
    }

    /**
     * @param array{config: string, targets: list<string>, json: bool, markdown: bool, output: string|null, no_color: bool, ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null, block_private_targets: bool, timeout: int, checks: list<string>, error: string|null} $parsed
     */
    private function configFrom(array $parsed): DomainHealthConfig
    {
        if ($parsed['config'] !== '') {
            return (new ConfigLoader())->load($parsed['config']);
        }

        return new DomainHealthConfig(
            array_map(
                static fn (string $url): ConfigTarget => new ConfigTarget($url),
                $parsed['targets'],
            ),
            $parsed['timeout'],
            $parsed['checks'],
        );
    }

    /**
     * @param array{config: string, targets: list<string>, json: bool, markdown: bool, output: string|null, no_color: bool, ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null, block_private_targets: bool, timeout: int, checks: list<string>, error: string|null} $parsed
     */
    private function parseTimeout(string $timeout, array &$parsed): int
    {
        if (!ctype_digit($timeout) || (int) $timeout < 1 || (int) $timeout > 120) {
            $parsed['error'] = 'Timeout must be an integer between 1 and 120 seconds.';

            return $parsed['timeout'];
        }

        return (int) $timeout;
    }

    /**
     * @param array{config: string, targets: list<string>, json: bool, markdown: bool, output: string|null, no_color: bool, ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null, block_private_targets: bool, timeout: int, checks: list<string>, error: string|null} $parsed
     * @return list<string>
     */
    private function parseChecks(string $checks, array &$parsed): array
    {
        $map = [
            'url' => 'url_validity',
            'url_validity' => 'url_validity',
            'host' => 'host_resolution',
            'host_resolution' => 'host_resolution',
            'http' => 'http_status',
            'http_status' => 'http_status',
            'redirect' => 'redirect',
            'dns' => 'dns',
            'ssl' => 'ssl_expiry',
            'ssl_expiry' => 'ssl_expiry',
            'headers' => 'security_headers',
            'security_headers' => 'security_headers',
            'seo' => 'seo',
            'pagespeed' => 'pagespeed',
            'ssllabs' => 'ssllabs',
            'crtsh' => 'crtsh',
            'cloudflare' => 'cloudflare',
        ];
        $enabled = [];

        foreach (array_filter(array_map('trim', explode(',', $checks))) as $check) {
            if (!array_key_exists($check, $map)) {
                $parsed['error'] = 'Unknown check: ' . $check;

                return $enabled;
            }

            $enabled[] = $map[$check];
        }

        if ($enabled !== []) {
            array_unshift($enabled, 'url_validity');
        }

        return array_values(array_unique($enabled));
    }

    /**
     * @param array<string, mixed> $options
     * @param array{config: string, targets: list<string>, json: bool, markdown: bool, output: string|null, no_color: bool, ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null, block_private_targets: bool, timeout: int, checks: list<string>, error: string|null} $parsed
     * @return array<string, mixed>
     */
    private function contextOptions(array $options, array $parsed): array
    {
        if ($parsed['fail_on_ssl_days'] !== null) {
            $options['ssl_expiry_warn_days'] = $parsed['fail_on_ssl_days'];
        }

        if ($parsed['block_private_targets']) {
            $options['block_private_targets'] = true;
        }

        return $options;
    }

    /**
     * @param array{config: string, targets: list<string>, json: bool, markdown: bool, output: string|null, no_color: bool, ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null, block_private_targets: bool, timeout: int, checks: list<string>, error: string|null} $parsed
     * @return array{ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null}
     */
    private function ciOptions(array $parsed): array
    {
        return [
            'ci' => $parsed['ci'],
            'fail_on_warn' => $parsed['fail_on_warn'],
            'fail_on_missing_header' => $parsed['fail_on_missing_header'],
            'fail_on_ssl_days' => $parsed['fail_on_ssl_days'],
        ];
    }

    /**
     * @param array{config: string, targets: list<string>, json: bool, markdown: bool, output: string|null, no_color: bool, ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null, block_private_targets: bool, timeout: int, checks: list<string>, error: string|null} $parsed
     */
    private function parsePositiveInteger(string $value, string $option, array &$parsed): int
    {
        if (!ctype_digit($value) || (int) $value < 1 || (int) $value > 3650) {
            $parsed['error'] = $option . ' must be an integer between 1 and 3650.';

            return 1;
        }

        return (int) $value;
    }

    private function canWriteOutput(string $path): bool
    {
        if (is_dir($path)) {
            return false;
        }

        if (file_exists($path)) {
            return is_writable($path);
        }

        $directory = dirname($path);

        return is_dir($directory) && is_writable($directory);
    }

    /**
     * @param resource $stream
     */
    private function write(mixed $stream, string $message): void
    {
        fwrite($stream, $message);
    }
}
