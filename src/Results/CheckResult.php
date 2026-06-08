<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Results;

final class CheckResult
{
    /**
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        private readonly CheckStatus $status,
        private readonly string $message,
        private readonly array $metadata = [],
        private readonly string $name = '',
    ) {
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public static function ok(string $message, array $metadata = [], string $name = ''): self
    {
        return new self(CheckStatus::Ok, $message, $metadata, $name);
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public static function info(string $message, array $metadata = [], string $name = ''): self
    {
        return new self(CheckStatus::Info, $message, $metadata, $name);
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public static function warn(string $message, array $metadata = [], string $name = ''): self
    {
        return new self(CheckStatus::Warn, $message, $metadata, $name);
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public static function fail(string $message, array $metadata = [], string $name = ''): self
    {
        return new self(CheckStatus::Fail, $message, $metadata, $name);
    }

    public function status(): CheckStatus
    {
        return $this->status;
    }

    public function message(): string
    {
        return $this->message;
    }

    /**
     * @return array<string, mixed>
     */
    public function metadata(): array
    {
        return $this->metadata;
    }

    public function name(): string
    {
        return $this->name;
    }

    /**
     * @return array{name: string, status: string, label: string, message: string, metadata: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'status' => $this->status->value,
            'label' => $this->name,
            'message' => $this->message,
            'metadata' => $this->metadata,
        ];
    }
}
