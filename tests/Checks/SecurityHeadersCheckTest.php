<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Checks;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Checks\SecurityHeadersCheck;
use LukmanSs\PhpDomainHealth\Http\HttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpError;
use LukmanSs\PhpDomainHealth\Http\HttpResponse;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\CheckStatus;
use PHPUnit\Framework\TestCase;

final class SecurityHeadersCheckTest extends TestCase
{
    public function test_it_returns_ok_for_found_security_headers(): void
    {
        $check = new SecurityHeadersCheck(new SecurityHeadersFakeHttpClient(new HttpResponse(
            url: 'https://example.com',
            effectiveUrl: 'https://example.com',
            statusCode: 200,
            headers: [
                'strict-transport-security' => ['max-age=31536000'],
                'content-security-policy' => ['default-src self'],
                'x-frame-options' => ['DENY'],
                'x-content-type-options' => ['nosniff'],
                'referrer-policy' => ['strict-origin-when-cross-origin'],
                'permissions-policy' => ['geolocation=()'],
            ],
        )));

        $results = $check->run('https://example.com', new CheckContext());

        self::assertSame([
            'ok' => 6,
            'info' => 0,
            'warn' => 0,
            'fail' => 0,
        ], $results->summary());
        self::assertSame('Strict-Transport-Security found', $results->all()[0]->message());
        self::assertSame('max-age=31536000', $results->all()[0]->metadata()['headers']['strict-transport-security']);
    }

    public function test_it_warns_for_missing_required_headers_and_infos_for_optional_headers(): void
    {
        $check = new SecurityHeadersCheck(new SecurityHeadersFakeHttpClient(new HttpResponse(
            url: 'https://example.com',
            effectiveUrl: 'https://example.com',
            statusCode: 200,
            headers: [
                'strict-transport-security' => ['max-age=31536000'],
            ],
        )));

        $results = $check->run('https://example.com', new CheckContext());

        self::assertSame([
            'ok' => 1,
            'info' => 2,
            'warn' => 3,
            'fail' => 0,
        ], $results->summary());
        self::assertSame('Missing Content-Security-Policy', $results->all()[1]->message());
        self::assertSame(CheckStatus::Warn, $results->all()[1]->status());
        self::assertSame('Missing Referrer-Policy', $results->all()[4]->message());
        self::assertSame(CheckStatus::Info, $results->all()[4]->status());
    }

    public function test_it_uses_timeout_from_context(): void
    {
        $client = new SecurityHeadersFakeHttpClient(new HttpResponse(
            url: 'https://example.com',
            effectiveUrl: 'https://example.com',
            statusCode: 200,
        ));
        $check = new SecurityHeadersCheck($client);

        $check->run('https://example.com', new CheckContext(timeout: 9));

        self::assertSame(9, $client->lastOptions['timeout']);
    }

    public function test_it_returns_fail_for_invalid_url_without_requesting(): void
    {
        $client = new SecurityHeadersFakeHttpClient(new HttpResponse(
            url: 'https://example.com',
            effectiveUrl: 'https://example.com',
            statusCode: 200,
        ));
        $check = new SecurityHeadersCheck($client);

        $result = $check->run('https://not a url', new CheckContext());

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('Security headers check skipped: URL is invalid', $result->message());
        self::assertSame(0, $client->calls);
    }

    public function test_it_returns_fail_for_http_client_error(): void
    {
        $check = new SecurityHeadersCheck(new SecurityHeadersFakeHttpClient(HttpError::fromCurl(
            CURLE_OPERATION_TIMEDOUT,
            'Operation timed out',
        )));

        $result = $check->run('https://example.com', new CheckContext());

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('Security headers check failed: timeout', $result->message());
        self::assertSame('timeout', $result->metadata()['error_type']);
    }
}

final class SecurityHeadersFakeHttpClient implements HttpClient
{
    public int $calls = 0;

    /**
     * @var array<string, mixed>
     */
    public array $lastOptions = [];

    public function __construct(
        private readonly HttpResponse|HttpError $response,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function get(string $url, array $options = []): HttpResponse
    {
        $this->calls++;
        $this->lastOptions = $options;

        if ($this->response instanceof HttpError) {
            throw $this->response;
        }

        return $this->response;
    }
}
