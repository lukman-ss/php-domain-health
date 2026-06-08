<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Ssl;

interface SslCertificateFetcher
{
    public function fetch(string $host, int $timeout = 10): SslCertificate;
}
