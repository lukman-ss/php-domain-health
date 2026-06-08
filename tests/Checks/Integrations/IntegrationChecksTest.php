<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Checks\Integrations;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Checks\Integrations\CloudflareIntegrationCheck;
use LukmanSs\PhpDomainHealth\Checks\Integrations\CrtShIntegrationCheck;
use LukmanSs\PhpDomainHealth\Checks\Integrations\PageSpeedIntegrationCheck;
use LukmanSs\PhpDomainHealth\Checks\Integrations\SslLabsIntegrationCheck;
use LukmanSs\PhpDomainHealth\Http\HttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpError;
use LukmanSs\PhpDomainHealth\Http\HttpResponse;
use LukmanSs\PhpDomainHealth\Results\CheckStatus;
use PHPUnit\Framework\TestCase;

final class IntegrationChecksTest extends TestCase
{
    public function test_pagespeed_returns_score_when_available(): void
    {
        $check = new PageSpeedIntegrationCheck(new IntegrationFakeHttpClient(new HttpResponse(
            url: 'https://pagespeed.test',
            effectiveUrl: 'https://pagespeed.test',
            statusCode: 200,
            body: json_encode(['lighthouseResult' => ['categories' => ['performance' => ['score' => 0.97]]]]) ?: '',
        )));

        $result = $check->run('https://example.com', new CheckContext(options: [
            'integrations' => ['pagespeed' => ['enabled' => true]],
        ]));

        self::assertSame(CheckStatus::Ok, $result->status());
        self::assertSame('PageSpeed performance score: 97', $result->message());
    }

    public function test_pagespeed_api_failure_is_info(): void
    {
        $check = new PageSpeedIntegrationCheck(new IntegrationFakeHttpClient(HttpError::fromCurl(
            CURLE_OPERATION_TIMEDOUT,
            'Operation timed out',
        )));

        $result = $check->run('https://example.com', new CheckContext());

        self::assertSame(CheckStatus::Info, $result->status());
        self::assertSame('PageSpeed unavailable: timeout', $result->message());
    }

    public function test_pagespeed_invalid_json_includes_decode_error(): void
    {
        $check = new PageSpeedIntegrationCheck(new IntegrationFakeHttpClient(new HttpResponse(
            url: 'https://pagespeed.test',
            effectiveUrl: 'https://pagespeed.test',
            statusCode: 200,
            body: '{bad json',
        )));

        $result = $check->run('https://example.com', new CheckContext());

        self::assertSame(CheckStatus::Info, $result->status());
        self::assertSame('PageSpeed unavailable: invalid response', $result->message());
        self::assertIsString($result->metadata()['json_error']);
        self::assertNotSame('', $result->metadata()['json_error']);
    }

    public function test_ssl_labs_returns_grade(): void
    {
        $check = new SslLabsIntegrationCheck(new IntegrationFakeHttpClient(new HttpResponse(
            url: 'https://ssllabs.test',
            effectiveUrl: 'https://ssllabs.test',
            statusCode: 200,
            body: json_encode(['status' => 'READY', 'endpoints' => [['grade' => 'A+']]]) ?: '',
        )));

        $result = $check->run('https://example.com', new CheckContext());

        self::assertSame(CheckStatus::Ok, $result->status());
        self::assertSame('SSL Labs grade: A+', $result->message());
    }

    public function test_crtsh_returns_certificate_count(): void
    {
        $check = new CrtShIntegrationCheck(new IntegrationFakeHttpClient(new HttpResponse(
            url: 'https://crtsh.test',
            effectiveUrl: 'https://crtsh.test',
            statusCode: 200,
            body: json_encode([['id' => 1], ['id' => 2]]) ?: '',
        )));

        $result = $check->run('https://example.com', new CheckContext());

        self::assertSame(CheckStatus::Ok, $result->status());
        self::assertSame('crt.sh certificates found: 2', $result->message());
    }

    public function test_cloudflare_skips_without_credentials(): void
    {
        $client = new IntegrationFakeHttpClient(new HttpResponse(
            url: 'https://cloudflare.test',
            effectiveUrl: 'https://cloudflare.test',
            statusCode: 200,
        ));
        $check = new CloudflareIntegrationCheck($client);

        $result = $check->run('https://example.com', new CheckContext(options: [
            'integrations' => ['cloudflare' => ['enabled' => true]],
        ]));

        self::assertSame(CheckStatus::Info, $result->status());
        self::assertSame('Cloudflare skipped: api_token and zone_id are required', $result->message());
        self::assertSame(0, $client->calls);
    }

    public function test_cloudflare_returns_zone_when_configured(): void
    {
        $check = new CloudflareIntegrationCheck(new IntegrationFakeHttpClient(new HttpResponse(
            url: 'https://cloudflare.test',
            effectiveUrl: 'https://cloudflare.test',
            statusCode: 200,
            body: json_encode(['success' => true, 'result' => ['name' => 'example.com']]) ?: '',
        )));

        $result = $check->run('https://example.com', new CheckContext(options: [
            'integrations' => [
                'cloudflare' => [
                    'enabled' => true,
                    'api_token' => 'token',
                    'zone_id' => 'zone',
                ],
            ],
        ]));

        self::assertSame(CheckStatus::Ok, $result->status());
        self::assertSame('Cloudflare zone found: example.com', $result->message());
    }
}

final class IntegrationFakeHttpClient implements HttpClient
{
    public int $calls = 0;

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

        if ($this->response instanceof HttpError) {
            throw $this->response;
        }

        return $this->response;
    }
}
