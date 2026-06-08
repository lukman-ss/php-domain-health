<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Http;

use LukmanSs\PhpDomainHealth\Http\HttpError;
use PHPUnit\Framework\TestCase;

final class HttpErrorTest extends TestCase
{
    public function test_it_maps_dns_curl_error(): void
    {
        $error = HttpError::fromCurl(CURLE_COULDNT_RESOLVE_HOST, 'Could not resolve host');

        self::assertSame(HttpError::DNS, $error->type());
        self::assertSame(CURLE_COULDNT_RESOLVE_HOST, $error->curlCode());
        self::assertSame('Could not resolve host', $error->getMessage());
    }

    public function test_it_maps_timeout_curl_error(): void
    {
        $error = HttpError::fromCurl(CURLE_OPERATION_TIMEDOUT, 'Operation timed out');

        self::assertSame(HttpError::TIMEOUT, $error->type());
    }

    public function test_it_maps_ssl_curl_error(): void
    {
        $error = HttpError::fromCurl(CURLE_SSL_CONNECT_ERROR, 'SSL connect error');

        self::assertSame(HttpError::SSL, $error->type());
    }

    public function test_it_maps_connection_curl_error(): void
    {
        $error = HttpError::fromCurl(CURLE_COULDNT_CONNECT, 'Could not connect');

        self::assertSame(HttpError::CONNECTION, $error->type());
    }
}
