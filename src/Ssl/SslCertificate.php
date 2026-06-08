<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Ssl;

use DateTimeImmutable;

final class SslCertificate
{
    public function __construct(
        private readonly string $issuer,
        private readonly string $commonName,
        private readonly DateTimeImmutable $validFrom,
        private readonly DateTimeImmutable $validTo,
    ) {
    }

    public function issuer(): string
    {
        return $this->issuer;
    }

    public function commonName(): string
    {
        return $this->commonName;
    }

    public function validFrom(): DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function validTo(): DateTimeImmutable
    {
        return $this->validTo;
    }

    public function daysRemaining(DateTimeImmutable $now): int
    {
        return (int) floor(($this->validTo->getTimestamp() - $now->getTimestamp()) / 86400);
    }
}
