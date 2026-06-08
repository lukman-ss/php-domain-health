<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Ssl;

use DateTimeImmutable;
use DateTimeZone;
use LukmanSs\PhpDomainHealth\Ssl\SslCertificate;
use PHPUnit\Framework\TestCase;

final class SslCertificateTest extends TestCase
{
    public function test_it_calculates_days_remaining(): void
    {
        $now = new DateTimeImmutable('2026-06-08 00:00:00', new DateTimeZone('UTC'));
        $certificate = new SslCertificate(
            issuer: 'Issuer',
            commonName: 'example.com',
            validFrom: $now->modify('-1 day'),
            validTo: $now->modify('+15 days'),
        );

        self::assertSame(15, $certificate->daysRemaining($now));
    }
}
