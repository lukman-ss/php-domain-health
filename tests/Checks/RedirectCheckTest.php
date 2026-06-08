<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Checks;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Checks\RedirectCheck;
use LukmanSs\PhpDomainHealth\Dns\DnsResolver;
use LukmanSs\PhpDomainHealth\Http\HttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpError;
use LukmanSs\PhpDomainHealth\Http\HttpResponse;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\CheckStatus;
use PHPUnit\Framework\TestCase;

final class RedirectCheckTest extends TestCase
{
    public function test_it_returns_ok_when_no_redirect_is_needed(): void
    {
        $check = new RedirectCheck(new RedirectFakeHttpClient([
            'https://example.com' => new HttpResponse(
                url: 'https://example.com',
                effectiveUrl: 'https://example.com',
                statusCode: 200,
            ),
        ]));

        $results = $check->run('https://example.com', new CheckContext());

        self::assertSame([
            'ok' => 2,
            'info' => 0,
            'warn' => 0,
            'fail' => 0,
        ], $results->summary());
        self::assertSame('Redirect: no redirect needed', $results->all()[0]->message());
        self::assertSame('Final URL: https://example.com', $results->all()[1]->message());
    }

    public function test_it_detects_http_to_https_redirect(): void
    {
        $check = new RedirectCheck(new RedirectFakeHttpClient([
            'http://example.com' => new HttpResponse(
                url: 'http://example.com',
                effectiveUrl: 'http://example.com',
                statusCode: 301,
                headers: ['location' => ['https://example.com']],
            ),
            'https://example.com' => new HttpResponse(
                url: 'https://example.com',
                effectiveUrl: 'https://example.com',
                statusCode: 200,
            ),
        ]));

        $results = $check->run('http://example.com', new CheckContext());

        self::assertSame(CheckStatus::Ok, $results->all()[0]->status());
        self::assertSame('Redirect: http://example.com -> https://example.com', $results->all()[0]->message());
        self::assertSame(['http://example.com', 'https://example.com'], $results->all()[0]->metadata()['chain']);
    }

    public function test_it_warns_when_final_url_is_not_https(): void
    {
        $check = new RedirectCheck(new RedirectFakeHttpClient([
            'http://example.com' => new HttpResponse(
                url: 'http://example.com',
                effectiveUrl: 'http://example.com',
                statusCode: 200,
            ),
        ]));

        $results = $check->run('http://example.com', new CheckContext());

        self::assertSame(CheckStatus::Warn, $results->all()[1]->status());
        self::assertSame('Final URL not HTTPS: http://example.com', $results->all()[1]->message());
    }

    public function test_it_warns_when_redirect_chain_is_too_long(): void
    {
        $check = new RedirectCheck(new RedirectFakeHttpClient([
            'https://example.com' => $this->redirect('https://example.com', 'https://example.com/1'),
            'https://example.com/1' => $this->redirect('https://example.com/1', 'https://example.com/2'),
            'https://example.com/2' => $this->redirect('https://example.com/2', 'https://example.com/3'),
        ]));

        $result = $check->run('https://example.com', new CheckContext(options: [
            'max_redirects' => 2,
        ]));

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Warn, $result->status());
        self::assertSame('Redirect: more than 2 redirects', $result->message());
        self::assertSame([
            'https://example.com',
            'https://example.com/1',
            'https://example.com/2',
            'https://example.com/3',
        ], $result->metadata()['chain']);
    }

    public function test_it_fails_when_redirect_loop_is_detected(): void
    {
        $check = new RedirectCheck(new RedirectFakeHttpClient([
            'https://example.com' => $this->redirect('https://example.com', 'https://example.com/a'),
            'https://example.com/a' => $this->redirect('https://example.com/a', 'https://example.com'),
        ]));

        $result = $check->run('https://example.com', new CheckContext());

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('Redirect loop detected', $result->message());
        self::assertSame([
            'https://example.com',
            'https://example.com/a',
            'https://example.com',
        ], $result->metadata()['chain']);
    }

    public function test_it_fails_when_redirect_target_has_unsupported_scheme(): void
    {
        $check = new RedirectCheck(new RedirectFakeHttpClient([
            'https://example.com' => $this->redirect('https://example.com', 'ftp://example.com/file'),
        ]));

        $result = $check->run('https://example.com', new CheckContext());

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('Redirect target URL is invalid', $result->message());
        self::assertSame('URL scheme must be http or https.', $result->metadata()['reason']);
    }

    public function test_it_resolves_relative_redirect_locations(): void
    {
        $check = new RedirectCheck(new RedirectFakeHttpClient([
            'https://example.com/docs/current/page?old=1' => $this->redirect(
                'https://example.com/docs/current/page?old=1',
                '../login?next=./dashboard#top',
            ),
            'https://example.com/docs/login?next=./dashboard#top' => $this->redirect(
                'https://example.com/docs/login?next=./dashboard#top',
                '?page=2',
            ),
            'https://example.com/docs/login?page=2' => $this->redirect(
                'https://example.com/docs/login?page=2',
                '#section',
            ),
            'https://example.com/docs/login?page=2#section' => new HttpResponse(
                url: 'https://example.com/docs/login?page=2#section',
                effectiveUrl: 'https://example.com/docs/login?page=2#section',
                statusCode: 200,
            ),
        ]));

        $results = $check->run('https://example.com/docs/current/page?old=1', new CheckContext());

        self::assertSame([
            'https://example.com/docs/current/page?old=1',
            'https://example.com/docs/login?next=./dashboard#top',
            'https://example.com/docs/login?page=2',
            'https://example.com/docs/login?page=2#section',
        ], $results->all()[0]->metadata()['chain']);
        self::assertSame('Final URL: https://example.com/docs/login?page=2#section', $results->all()[1]->message());
    }

    public function test_it_can_block_redirect_to_private_target(): void
    {
        $check = new RedirectCheck(new RedirectFakeHttpClient([
            'https://example.com' => $this->redirect('https://example.com', 'http://127.0.0.1/admin'),
        ]));

        $result = $check->run('https://example.com', new CheckContext(options: [
            'block_private_targets' => true,
        ]));

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('Redirect target is private or local', $result->message());
    }

    public function test_it_can_block_redirect_to_hostname_that_resolves_to_private_address(): void
    {
        $check = new RedirectCheck(
            new RedirectFakeHttpClient([
                'https://example.com' => $this->redirect('https://example.com', 'https://internal.example.test/admin'),
            ]),
            new RedirectFakeDnsResolver([
                DNS_A => [['ip' => '10.0.0.5']],
            ]),
        );

        $result = $check->run('https://example.com', new CheckContext(options: [
            'block_private_targets' => true,
        ]));

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('Redirect target is private or local', $result->message());
        self::assertSame('https://internal.example.test/admin', $result->metadata()['target_url']);
    }

    public function test_it_returns_fail_for_invalid_url_without_requesting(): void
    {
        $client = new RedirectFakeHttpClient([]);
        $check = new RedirectCheck($client);

        $result = $check->run('https://not a url', new CheckContext());

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('Redirect check skipped: URL is invalid', $result->message());
        self::assertSame(0, $client->calls);
    }

    public function test_it_returns_fail_for_http_client_error(): void
    {
        $check = new RedirectCheck(new RedirectFakeHttpClient([
            'https://example.com' => HttpError::fromCurl(CURLE_OPERATION_TIMEDOUT, 'Operation timed out'),
        ]));

        $result = $check->run('https://example.com', new CheckContext());

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertSame(CheckStatus::Fail, $result->status());
        self::assertSame('Redirect check failed: timeout', $result->message());
        self::assertSame('timeout', $result->metadata()['error_type']);
    }

    private function redirect(string $url, string $location): HttpResponse
    {
        return new HttpResponse(
            url: $url,
            effectiveUrl: $url,
            statusCode: 301,
            headers: ['location' => [$location]],
        );
    }
}

final class RedirectFakeHttpClient implements HttpClient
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
            statusCode: 200,
        );

        if ($response instanceof HttpError) {
            throw $response;
        }

        return $response;
    }
}

final class RedirectFakeDnsResolver implements DnsResolver
{
    /**
     * @param array<int, list<array<string, mixed>>> $records
     */
    public function __construct(
        private readonly array $records,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function records(string $host, int $type): array
    {
        return $this->records[$type] ?? [];
    }
}
