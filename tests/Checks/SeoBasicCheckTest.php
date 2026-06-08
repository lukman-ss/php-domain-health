<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Checks;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Checks\SeoBasicCheck;
use LukmanSs\PhpDomainHealth\Http\HttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpError;
use LukmanSs\PhpDomainHealth\Http\HttpResponse;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\CheckStatus;
use PHPUnit\Framework\TestCase;

final class SeoBasicCheckTest extends TestCase
{
    public function test_it_detects_seo_files_and_html_tags(): void
    {
        $check = new SeoBasicCheck(new SeoFakeHttpClient([
            'https://example.com/robots.txt' => $this->response('https://example.com/robots.txt', 200),
            'https://example.com/sitemap.xml' => $this->response('https://example.com/sitemap.xml', 200),
            'https://example.com' => $this->response('https://example.com', 200, <<<HTML
                <!doctype html>
                <html>
                    <head>
                        <link rel="canonical" href="https://example.com/" />
                        <title>Example Website</title>
                        <meta name="description" content="Example description" />
                        <meta property="og:title" content="Example OG Title" />
                        <meta property="og:image" content="https://example.com/og.png" />
                    </head>
                    <body><h1>Example Heading</h1></body>
                </html>
                HTML),
        ]));

        $results = $check->run('https://example.com', new CheckContext());

        self::assertSame([
            'ok' => 8,
            'info' => 0,
            'warn' => 0,
            'fail' => 0,
        ], $results->summary());
        self::assertSame('robots.txt found', $results->all()[0]->message());
        self::assertSame('sitemap.xml found', $results->all()[1]->message());
        self::assertSame('Canonical found: https://example.com/', $results->all()[2]->message());
        self::assertSame('Title found: Example Website', $results->all()[3]->message());
        self::assertSame('Example description', $results->all()[3]->metadata()['tags']['description']);
    }

    public function test_missing_required_html_tags_warn_and_optional_tags_info(): void
    {
        $check = new SeoBasicCheck(new SeoFakeHttpClient([
            'https://example.com/robots.txt' => $this->response('https://example.com/robots.txt', 404),
            'https://example.com/sitemap.xml' => $this->response('https://example.com/sitemap.xml', 404),
            'https://example.com' => $this->response('https://example.com', 200, '<html><body></body></html>'),
        ]));

        $results = $check->run('https://example.com', new CheckContext());

        self::assertSame([
            'ok' => 0,
            'info' => 5,
            'warn' => 3,
            'fail' => 0,
        ], $results->summary());
        self::assertSame('robots.txt not found', $results->all()[0]->message());
        self::assertSame(CheckStatus::Warn, $results->all()[3]->status());
        self::assertSame('Title not found', $results->all()[3]->message());
        self::assertSame(CheckStatus::Info, $results->all()[6]->status());
        self::assertSame('og:title not found', $results->all()[6]->message());
    }

    public function test_it_limits_html_bytes_parsed(): void
    {
        $check = new SeoBasicCheck(new SeoFakeHttpClient([
            'https://example.com/robots.txt' => $this->response('https://example.com/robots.txt', 404),
            'https://example.com/sitemap.xml' => $this->response('https://example.com/sitemap.xml', 404),
            'https://example.com' => $this->response('https://example.com', 200, '<title>Very Long Title</title>'),
        ]));

        $results = $check->run('https://example.com', new CheckContext(options: [
            'seo_html_limit_bytes' => 10,
        ]));

        self::assertSame(10, $results->all()[2]->metadata()['html_bytes_parsed']);
        self::assertTrue($results->all()[2]->metadata()['html_limited']);
    }

    public function test_invalid_html_is_handled_gracefully(): void
    {
        $check = new SeoBasicCheck(new SeoFakeHttpClient([
            'https://example.com/robots.txt' => $this->response('https://example.com/robots.txt', 404),
            'https://example.com/sitemap.xml' => $this->response('https://example.com/sitemap.xml', 404),
            'https://example.com' => $this->response('https://example.com', 200, '<html><head><title>Broken'),
        ]));

        $results = $check->run('https://example.com', new CheckContext());

        self::assertSame('Title found: Broken', $results->all()[3]->message());
    }

    public function test_it_returns_fail_for_invalid_url_without_requesting(): void
    {
        $client = new SeoFakeHttpClient([]);
        $check = new SeoBasicCheck($client);

        $result = $check->run('https://not a url', new CheckContext());

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('SEO check skipped: URL is invalid', $result->message());
        self::assertSame(0, $client->calls);
    }

    public function test_html_request_error_is_returned_after_file_checks(): void
    {
        $check = new SeoBasicCheck(new SeoFakeHttpClient([
            'https://example.com/robots.txt' => $this->response('https://example.com/robots.txt', 200),
            'https://example.com/sitemap.xml' => $this->response('https://example.com/sitemap.xml', 404),
            'https://example.com' => HttpError::fromCurl(CURLE_OPERATION_TIMEDOUT, 'Operation timed out'),
        ]));

        $results = $check->run('https://example.com', new CheckContext());

        self::assertSame('SEO HTML check failed: timeout', $results->all()[2]->message());
        self::assertSame(CheckStatus::Fail, $results->all()[2]->status());
    }

    private function response(string $url, int $statusCode, string $body = ''): HttpResponse
    {
        return new HttpResponse(
            url: $url,
            effectiveUrl: $url,
            statusCode: $statusCode,
            body: $body,
        );
    }
}

final class SeoFakeHttpClient implements HttpClient
{
    public int $calls = 0;

    /**
     * @param array<string, HttpResponse|HttpError> $responses
     */
    public function __construct(
        private readonly array $responses,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function get(string $url, array $options = []): HttpResponse
    {
        $this->calls++;
        $response = $this->responses[$url] ?? new HttpResponse(
            url: $url,
            effectiveUrl: $url,
            statusCode: 404,
        );

        if ($response instanceof HttpError) {
            throw $response;
        }

        return $response;
    }
}
