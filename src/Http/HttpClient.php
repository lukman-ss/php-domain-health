<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Http;

interface HttpClient
{
    /**
     * @param array<string, mixed> $options
     */
    public function get(string $url, array $options = []): HttpResponse;
}
