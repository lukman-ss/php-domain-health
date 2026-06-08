<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Console;

use LukmanSs\PhpDomainHealth\Console\Application;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    public function test_it_prints_version(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runApplication(['domain-health', '--version']);

        self::assertSame(0, $exitCode);
        self::assertSame('php-domain-health 0.1.0' . PHP_EOL, $stdout);
        self::assertSame('', $stderr);
    }

    public function test_it_returns_fail_for_invalid_url(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runApplication([
            'domain-health',
            'check',
            'not a url',
            '--no-color',
        ]);

        self::assertSame(2, $exitCode);
        self::assertStringContainsString('Domain Health Report: https://not a url', $stdout);
        self::assertStringContainsString('[FAIL] URL is invalid', $stdout);
        self::assertStringContainsString('Summary: OK 0 | INFO 0 | WARN 0 | FAIL 8', $stdout);
        self::assertSame('', $stderr);
    }

    public function test_it_outputs_json_for_invalid_url(): void
    {
        [$exitCode, $stdout] = $this->runApplication([
            'domain-health',
            'check',
            'not a url',
            '--json',
            '--timeout=7',
        ]);

        $payload = json_decode($stdout, true);

        self::assertSame(2, $exitCode);
        self::assertSame('https://not a url', $payload['url']);
        self::assertSame(7, $payload['timeout']);
        self::assertSame('fail', $payload['status']);
        self::assertSame(2, $payload['exit_code']);
        self::assertSame([
            'ok' => 0,
            'info' => 0,
            'warn' => 0,
            'fail' => 8,
        ], $payload['summary']);
    }

    public function test_it_outputs_markdown_for_invalid_url(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runApplication([
            'domain-health',
            'check',
            'not a url',
            '--markdown',
        ]);

        self::assertSame(2, $exitCode);
        self::assertStringContainsString('# Domain Health Report', $stdout);
        self::assertStringContainsString('- URL: `https://not a url`', $stdout);
        self::assertStringContainsString('| URL is valid | FAIL | URL is invalid: URL must not be empty or contain whitespace. |', $stdout);
        self::assertSame('', $stderr);
    }

    public function test_it_writes_selected_format_to_output_file(): void
    {
        $path = sys_get_temp_dir() . '/domain-health-report-' . bin2hex(random_bytes(6)) . '.md';

        try {
            [$exitCode, $stdout, $stderr] = $this->runApplication([
                'domain-health',
                'check',
                'not a url',
                '--markdown',
                '--output=' . $path,
            ]);

            self::assertSame(2, $exitCode);
            self::assertSame('', $stdout);
            self::assertSame('', $stderr);
            self::assertFileExists($path);
            self::assertStringContainsString('# Domain Health Report', file_get_contents($path) ?: '');
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_it_rejects_conflicting_output_formats(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runApplication([
            'domain-health',
            'check',
            'example.com',
            '--json',
            '--markdown',
        ]);

        self::assertSame(2, $exitCode);
        self::assertSame('', $stdout);
        self::assertSame('Choose only one output format: --json or --markdown.' . PHP_EOL, $stderr);
    }

    public function test_it_rejects_unwritable_output_path(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runApplication([
            'domain-health',
            'check',
            'example.com',
            '--output=' . sys_get_temp_dir(),
        ]);

        self::assertSame(2, $exitCode);
        self::assertSame('', $stdout);
        self::assertStringContainsString('Output path is not writable:', $stderr);
    }

    public function test_it_rejects_invalid_fail_on_ssl_days(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runApplication([
            'domain-health',
            'check',
            'example.com',
            '--fail-on-ssl-days=0',
        ]);

        self::assertSame(2, $exitCode);
        self::assertSame('', $stdout);
        self::assertSame('--fail-on-ssl-days must be an integer between 1 and 3650.' . PHP_EOL, $stderr);
    }

    public function test_scan_command_uses_config_file(): void
    {
        $path = $this->tempConfig([
            'urls' => [
                'valid.test',
                ['url' => 'not a url', 'timeout' => 3],
            ],
            'timeout' => 8,
            'checks' => [
                'url' => true,
            ],
        ]);

        try {
            [$exitCode, $stdout, $stderr] = $this->runApplication([
                'domain-health',
                'scan',
                '--config=' . $path,
                '--json',
            ]);

            $payload = json_decode($stdout, true);

            self::assertSame(2, $exitCode);
            self::assertSame('', $stderr);
            self::assertCount(2, $payload);
            self::assertSame('https://valid.test', $payload[0]['url']);
            self::assertSame(8, $payload[0]['timeout']);
            self::assertSame('ok', $payload[0]['status']);
            self::assertCount(1, $payload[0]['checks']);
            self::assertSame('https://not a url', $payload[1]['url']);
            self::assertSame(3, $payload[1]['timeout']);
            self::assertSame('fail', $payload[1]['status']);
        } finally {
            unlink($path);
        }
    }

    public function test_scan_config_with_all_checks_disabled_runs_no_checks(): void
    {
        $path = $this->tempConfig([
            'urls' => ['example.com'],
            'checks' => [
                'http' => false,
                'dns' => false,
            ],
        ]);

        try {
            [$exitCode, $stdout, $stderr] = $this->runApplication([
                'domain-health',
                'scan',
                '--config=' . $path,
                '--json',
            ]);

            $payload = json_decode($stdout, true);

            self::assertSame(0, $exitCode);
            self::assertSame('', $stderr);
            self::assertSame('https://example.com', $payload[0]['url']);
            self::assertSame([
                'ok' => 0,
                'info' => 0,
                'warn' => 0,
                'fail' => 0,
            ], $payload[0]['summary']);
            self::assertSame([], $payload[0]['checks']);
        } finally {
            unlink($path);
        }
    }

    public function test_scan_command_accepts_multiple_targets_from_arguments(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runApplication([
            'domain-health',
            'scan',
            'valid.test',
            'not a url',
            '--checks=url',
            '--timeout=4',
            '--no-color',
        ]);

        self::assertSame(2, $exitCode);
        self::assertSame('', $stderr);
        self::assertStringContainsString('[1/2] Scanning https://valid.test...', $stdout);
        self::assertStringContainsString('[2/2] Scanning https://not a url...', $stdout);
        self::assertStringContainsString('| https://valid.test | OK', $stdout);
        self::assertStringContainsString('| https://not a url  | FAIL', $stdout);
        self::assertStringContainsString('Final Summary: URLs 2 | OK 1 | INFO 0 | WARN 0 | FAIL 1', $stdout);
    }

    public function test_scan_json_from_arguments_has_no_progress_output(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runApplication([
            'domain-health',
            'scan',
            'valid.test',
            'not a url',
            '--checks=url',
            '--json',
        ]);

        $payload = json_decode($stdout, true);

        self::assertSame(2, $exitCode);
        self::assertSame('', $stderr);
        self::assertIsArray($payload);
        self::assertCount(2, $payload);
        self::assertStringNotContainsString('Scanning', $stdout);
    }

    public function test_scan_command_rejects_config_and_direct_targets_together(): void
    {
        $path = $this->tempConfig([
            'urls' => ['example.com'],
            'checks' => ['url' => true],
        ]);

        try {
            [$exitCode, $stdout, $stderr] = $this->runApplication([
                'domain-health',
                'scan',
                'example.org',
                '--config=' . $path,
            ]);

            self::assertSame(2, $exitCode);
            self::assertSame('', $stdout);
            self::assertSame('Choose either scan targets or --config, not both.' . PHP_EOL, $stderr);
        } finally {
            unlink($path);
        }
    }

    public function test_scan_command_rejects_unknown_direct_check(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runApplication([
            'domain-health',
            'scan',
            'example.com',
            '--checks=url,nope',
        ]);

        self::assertSame(2, $exitCode);
        self::assertSame('', $stdout);
        self::assertSame('Unknown check: nope' . PHP_EOL, $stderr);
    }

    public function test_scan_command_accepts_ci_flags(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runApplication([
            'domain-health',
            'scan',
            'valid.test',
            '--checks=url',
            '--ci',
            '--fail-on-warn',
            '--fail-on-ssl-days=30',
        ]);

        self::assertSame(0, $exitCode);
        self::assertSame('', $stderr);
        self::assertStringContainsString('Final Summary: URLs 1 | OK 1 | INFO 0 | WARN 0 | FAIL 0', $stdout);
    }

    public function test_scan_command_reports_config_errors(): void
    {
        [$exitCode, $stdout, $stderr] = $this->runApplication([
            'domain-health',
            'scan',
            '--config=/tmp/domain-health-missing-config.json',
        ]);

        self::assertSame(2, $exitCode);
        self::assertSame('', $stdout);
        self::assertStringContainsString('Config file not found:', $stderr);
    }

    /**
     * @param list<string> $argv
     * @return array{int, string, string}
     */
    private function runApplication(array $argv): array
    {
        $stdout = fopen('php://memory', 'w+');
        $stderr = fopen('php://memory', 'w+');

        self::assertIsResource($stdout);
        self::assertIsResource($stderr);

        $exitCode = (new Application($stdout, $stderr))->run($argv);

        rewind($stdout);
        rewind($stderr);

        return [
            $exitCode,
            stream_get_contents($stdout) ?: '',
            stream_get_contents($stderr) ?: '',
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function tempConfig(array $config): string
    {
        $path = tempnam(sys_get_temp_dir(), 'domain-health-config-');
        self::assertIsString($path);
        $jsonPath = $path . '.json';
        rename($path, $jsonPath);
        file_put_contents($jsonPath, json_encode($config));

        return $jsonPath;
    }
}
