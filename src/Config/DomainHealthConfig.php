<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Config;

final class DomainHealthConfig
{
    /**
     * @param list<ConfigTarget> $targets
     * @param list<string> $enabledChecks
     * @param array<string, mixed> $options
     */
    public function __construct(
        private readonly array $targets,
        private readonly int $timeout = 10,
        private readonly array $enabledChecks = [],
        private readonly array $options = [],
    ) {
    }

    /**
     * @return list<ConfigTarget>
     */
    public function targets(): array
    {
        return $this->targets;
    }

    public function timeout(): int
    {
        return $this->timeout;
    }

    /**
     * @return list<string>
     */
    public function enabledChecks(): array
    {
        return $this->enabledChecks;
    }

    /**
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return $this->options;
    }
}
