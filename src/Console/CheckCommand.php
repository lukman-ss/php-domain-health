<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Console;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\CheckRegistry;
use LukmanSs\PhpDomainHealth\CheckRunner;
use LukmanSs\PhpDomainHealth\Ci\CiPolicy;
use LukmanSs\PhpDomainHealth\Output\ConsoleFormatter;
use LukmanSs\PhpDomainHealth\Output\FormatterInterface;
use LukmanSs\PhpDomainHealth\Output\JsonFormatter;
use LukmanSs\PhpDomainHealth\Output\MarkdownFormatter;
use LukmanSs\PhpDomainHealth\Output\Report;
use LukmanSs\PhpDomainHealth\Support\UrlNormalizer;

final class CheckCommand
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

        $normalizedUrl = UrlNormalizer::normalize($parsed['target']);
        $context = new CheckContext(url: $normalizedUrl, timeout: $parsed['timeout'], options: $this->contextOptions($parsed));
        $results = (new CheckRunner(CheckRegistry::forContext($context)))->run($normalizedUrl, $context);
        $report = new Report($normalizedUrl, $parsed['timeout'], $results);
        $output = $this->formatterFor($parsed)->format($report);
        $exitCode = (new CiPolicy($this->ciOptions($parsed)))->exitCodeFor($report);

        if ($parsed['output'] !== null) {
            file_put_contents($parsed['output'], $output);

            return $exitCode;
        }

        $this->write($this->stdout, $output);

        return $exitCode;
    }

    /**
     * @param list<string> $arguments
     * @return array{target: string, json: bool, markdown: bool, output: string|null, timeout: int, no_color: bool, ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null, block_private_targets: bool, error: string|null}
     */
    private function parseArguments(array $arguments): array
    {
        $parsed = [
            'target' => '',
            'json' => false,
            'markdown' => false,
            'output' => null,
            'timeout' => 10,
            'no_color' => false,
            'ci' => false,
            'fail_on_warn' => false,
            'fail_on_missing_header' => false,
            'fail_on_ssl_days' => null,
            'block_private_targets' => false,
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

            if ($argument === '--output') {
                $index++;
                $output = $arguments[$index] ?? null;

                if ($output === null || trim($output) === '') {
                    $parsed['error'] = 'Missing value for --output.';

                    return $parsed;
                }

                $parsed['output'] = $output;
                continue;
            }

            if (str_starts_with($argument, '--output=')) {
                $output = substr($argument, 9);

                if (trim($output) === '') {
                    $parsed['error'] = 'Missing value for --output.';

                    return $parsed;
                }

                $parsed['output'] = $output;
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
                $days = $arguments[$index] ?? null;

                if ($days === null) {
                    $parsed['error'] = 'Missing value for --fail-on-ssl-days.';

                    return $parsed;
                }

                $parsed['fail_on_ssl_days'] = $this->parsePositiveInteger($days, '--fail-on-ssl-days', $parsed);
                continue;
            }

            if (str_starts_with($argument, '--fail-on-ssl-days=')) {
                $parsed['fail_on_ssl_days'] = $this->parsePositiveInteger(substr($argument, 19), '--fail-on-ssl-days', $parsed);
                continue;
            }

            if ($argument === '--no-color') {
                $parsed['no_color'] = true;
                continue;
            }

            if ($argument === '--timeout') {
                $index++;
                $timeout = $arguments[$index] ?? null;

                if ($timeout === null) {
                    $parsed['error'] = 'Missing value for --timeout.';

                    return $parsed;
                }

                $parsed['timeout'] = $this->parseTimeout($timeout, $parsed);
                continue;
            }

            if (str_starts_with($argument, '--timeout=')) {
                $parsed['timeout'] = $this->parseTimeout(substr($argument, 10), $parsed);
                continue;
            }

            if (str_starts_with($argument, '-')) {
                $parsed['error'] = "Unknown option: {$argument}";

                return $parsed;
            }

            if ($parsed['target'] !== '') {
                $parsed['error'] = 'Only one URL or domain can be checked at a time.';

                return $parsed;
            }

            $parsed['target'] = $argument;
        }

        if ($parsed['error'] !== null) {
            return $parsed;
        }

        if ($parsed['target'] === '') {
            $parsed['error'] = 'Missing URL or domain. Usage: domain-health check <url-or-domain>';
        }

        if ($parsed['json'] && $parsed['markdown']) {
            $parsed['error'] = 'Choose only one output format: --json or --markdown.';
        }

        return $parsed;
    }

    /**
     * @param array{target: string, json: bool, markdown: bool, output: string|null, timeout: int, no_color: bool, ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null, block_private_targets: bool, error: string|null} $parsed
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
     * @param array{target: string, json: bool, markdown: bool, output: string|null, timeout: int, no_color: bool, ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null, block_private_targets: bool, error: string|null} $parsed
     */
    private function formatterFor(array $parsed): FormatterInterface
    {
        if ($parsed['json']) {
            return new JsonFormatter();
        }

        if ($parsed['markdown']) {
            return new MarkdownFormatter();
        }

        return new ConsoleFormatter(!$parsed['no_color'] && !$this->isCiOrNonTty());
    }

    /**
     * @param array{target: string, json: bool, markdown: bool, output: string|null, timeout: int, no_color: bool, ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null, block_private_targets: bool, error: string|null} $parsed
     * @return array<string, mixed>
     */
    private function contextOptions(array $parsed): array
    {
        $options = [];

        if ($parsed['fail_on_ssl_days'] !== null) {
            $options['ssl_expiry_warn_days'] = $parsed['fail_on_ssl_days'];
        }

        if ($parsed['block_private_targets']) {
            $options['block_private_targets'] = true;
        }

        return $options;
    }

    /**
     * @param array{target: string, json: bool, markdown: bool, output: string|null, timeout: int, no_color: bool, ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null, block_private_targets: bool, error: string|null} $parsed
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
     * @param array{target: string, json: bool, markdown: bool, output: string|null, timeout: int, no_color: bool, ci: bool, fail_on_warn: bool, fail_on_missing_header: bool, fail_on_ssl_days: int|null, block_private_targets: bool, error: string|null} $parsed
     */
    private function parsePositiveInteger(string $value, string $option, array &$parsed): int
    {
        if (!ctype_digit($value) || (int) $value < 1 || (int) $value > 3650) {
            $parsed['error'] = $option . ' must be an integer between 1 and 3650.';

            return 1;
        }

        return (int) $value;
    }

    private function isCiOrNonTty(): bool
    {
        if (getenv('CI') !== false) {
            return true;
        }

        return function_exists('stream_isatty') && !stream_isatty($this->stdout);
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
