<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Checks;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Checks\HttpStatusCheck;
use LukmanSs\PhpDomainHealth\Http\HttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpError;
use LukmanSs\PhpDomainHealth\Http\HttpResponse;
use LukmanSs\PhpDomainHealth\Results\CheckStatus;
use PHPUnit\Framework\TestCase;

final class HttpStatusCheckTest extends TestCase
{
    public function test_it_returns_ok_results_for_successful_response(): void
    {
        $check = new HttpStatusCheck(new FakeHttpClient(new HttpResponse(
            url: 'https://example.com',
            effectiveUrl: 'https://example.com',
            statusCode: 200,
            headers: ['content-type' => ['text/html; charset=UTF-8']],
            responseTimeMs: 184.12,
        )));

        $results = $check->run('https://example.com', new CheckContext(timeout: 5));

        self::assertSame([
            'ok' => 3,
            'info' => 0,
            'warn' => 0,
            'fail' => 0,
        ], $results->summary());
        self::assertSame('HTTP Status: 200', $results->all()[0]->message());
        self::assertSame('Response time: 184.12ms', $results->all()[1]->message());
        self::assertSame('Content-Type: text/html; charset=UTF-8', $results->all()[2]->message());
    }

    public function test_it_warns_for_redirect_status_code(): void
    {
        $check = new HttpStatusCheck(new FakeHttpClient(new HttpResponse(
            url: 'https://example.com',
            effectiveUrl: 'https://example.com',
            statusCode: 301,
            headers: ['content-type' => ['text/html']],
        )));

        $results = $check->run('https://example.com', new CheckContext());

        self::assertSame(CheckStatus::Warn, $results->all()[0]->status());
        self::assertSame('HTTP Status: 301', $results->all()[0]->message());
    }

    public function test_it_fails_for_server_error_status_code(): void
    {
        $check = new HttpStatusCheck(new FakeHttpClient(new HttpResponse(
            url: 'https://example.com',
            effectiveUrl: 'https://example.com',
            statusCode: 500,
            headers: ['content-type' => ['text/html']],
        )));

        $results = $check->run('https://example.com', new CheckContext());

        self::assertSame(CheckStatus::Fail, $results->all()[0]->status());
        self::assertSame('HTTP Status: 500', $results->all()[0]->message());
    }

    public function test_it_uses_timeout_from_context(): void
    {
        $client = new FakeHttpClient(new HttpResponse(
            url: 'https://example.com',
            effectiveUrl: 'https://example.com',
            statusCode: 200,
        ));
        $check = new HttpStatusCheck($client);

        $check->run('https://example.com', new CheckContext(timeout: 7));

        self::assertSame(7, $client->lastOptions['timeout']);
    }

    public function test_it_returns_fail_result_for_timeout_error(): void
    {
        $check = new HttpStatusCheck(new FakeHttpClient(HttpError::fromCurl(
            CURLE_OPERATION_TIMEDOUT,
            'Operation timed out',
        )));

        $result = $check->run('https://example.com', new CheckContext());

        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('HTTP request failed: timeout', $result->message());
        self::assertSame('timeout', $result->metadata()['error_type']);
    }

    public function test_it_returns_fail_result_for_invalid_url_without_requesting(): void
    {
        $client = new FakeHttpClient(new HttpResponse(
            url: 'https://example.com',
            effectiveUrl: 'https://example.com',
            statusCode: 200,
        ));
        $check = new HttpStatusCheck($client);

        $result = $check->run('https://not a url', new CheckContext());

        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('HTTP request skipped: URL is invalid', $result->message());
        self::assertSame(0, $client->calls);
    }
}

final class FakeHttpClient implements HttpClient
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
