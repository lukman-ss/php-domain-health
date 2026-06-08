<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Config;

final class ConfigTarget
{
    public function __construct(
        private readonly string $url,
        private readonly ?int $timeout = null,
    ) {
    }

    public function url(): string
    {
        return $this->url;
    }

    public function timeout(): ?int
    {
        return $this->timeout;
    }
}
