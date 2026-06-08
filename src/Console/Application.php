<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Console;

use LukmanSs\PhpDomainHealth\DomainHealth;

final class Application
{
    private mixed $stdout;

    private mixed $stderr;

    /**
     * @param resource|null $stdout
     * @param resource|null $stderr
     */
    public function __construct(
        mixed $stdout = null,
        mixed $stderr = null,
    ) {
        $this->stdout = $stdout ?? STDOUT;
        $this->stderr = $stderr ?? STDERR;
    }

    /**
     * @param list<string> $argv
     */
    public function run(array $argv): int
    {
        $arguments = array_slice($argv, 1);

        if ($arguments === [] || in_array('--help', $arguments, true) || in_array('-h', $arguments, true)) {
            $this->write($this->stdout, $this->usage());

            return 0;
        }

        if (in_array('--version', $arguments, true) || in_array('-V', $arguments, true)) {
            $this->write($this->stdout, 'php-domain-health ' . DomainHealth::version() . PHP_EOL);

            return 0;
        }

        $command = array_shift($arguments);

        if ($command === 'check') {
            return (new CheckCommand($this->stdout, $this->stderr))->run($arguments);
        }

        if ($command === 'scan') {
            return (new ScanCommand($this->stdout, $this->stderr))->run($arguments);
        }

        $this->write($this->stderr, "Unknown command: {$command}" . PHP_EOL . PHP_EOL . $this->usage());

        return 2;
    }

    private function usage(): string
    {
        return <<<TEXT
php-domain-health

Usage:
  domain-health check <url-or-domain> [--json] [--timeout <seconds>] [--ci] [--no-color]
  domain-health scan <url-or-domain>... [--json] [--markdown] [--timeout <seconds>] [--checks=url,http,dns] [--ci]
  domain-health scan --config=domain-health.php [--json] [--markdown] [--output <path>] [--ci] [--no-color]
  domain-health --version

TEXT;
    }

    /**
     * @param resource $stream
     */
    private function write(mixed $stream, string $message): void
    {
        fwrite($stream, $message);
    }
}
