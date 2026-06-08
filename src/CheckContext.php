<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth;

final class CheckContext
{
    /**
     * @param array<string, mixed> $options
     * @param list<string> $enabledChecks
     */
    public function __construct(
        private readonly string $url = '',
        private readonly int $timeout = 10,
        private readonly array $options = [],
        private readonly array $enabledChecks = [],
    ) {
    }

    public function url(): string
    {
        return $this->url;
    }

    public function timeout(): int
    {
        return $this->timeout;
    }

    /**
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return $this->options;
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return $this->options[$key] ?? $default;
    }

    /**
     * @return list<string>
     */
    public function enabledChecks(): array
    {
        return $this->enabledChecks;
    }

    public function isCheckEnabled(string $checkName): bool
    {
        if ($this->enabledChecks === [] && (bool) $this->option('checks_configured', false)) {
            return false;
        }

        return $this->enabledChecks === [] || in_array($checkName, $this->enabledChecks, true);
    }
}
