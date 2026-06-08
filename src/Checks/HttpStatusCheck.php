<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Checks;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Contracts\CheckInterface;
use LukmanSs\PhpDomainHealth\Http\CurlHttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpError;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\ResultCollection;
use LukmanSs\PhpDomainHealth\Support\UrlNormalizer;

final class HttpStatusCheck implements CheckInterface
{
    public function __construct(
        private readonly HttpClient $client = new CurlHttpClient(),
    ) {
    }

    public function name(): string
    {
        return 'http_status';
    }

    public function run(string $url, CheckContext $context): CheckResult|ResultCollection
    {
        if (!UrlNormalizer::isValid($url)) {
            return CheckResult::fail('HTTP request skipped: URL is invalid', [
                'url' => $url,
                'error_type' => 'invalid_url',
            ], 'HTTP Status');
        }

        try {
            $response = $this->client->get($url, [
                'timeout' => $context->timeout(),
                'max_redirects' => (int) $context->option('max_redirects', 5),
                'user_agent' => (string) $context->option('user_agent', 'php-domain-health/0.1'),
                'include_body' => false,
            ]);
        } catch (HttpError $error) {
            return CheckResult::fail($this->errorMessage($error), [
                'url' => $url,
                'error_type' => $error->type(),
                'curl_code' => $error->curlCode(),
                'error_message' => $error->getMessage(),
            ], 'HTTP Status');
        }

        $statusCode = $response->statusCode();
        $contentType = $response->firstHeader('content-type');

        return new ResultCollection(
            $this->statusResult($statusCode, $response->effectiveUrl()),
            CheckResult::ok('Response time: ' . $this->formatMilliseconds($response->responseTimeMs()), [
                'response_time_ms' => $response->responseTimeMs(),
            ], 'Response time'),
            $contentType !== null
                ? CheckResult::ok('Content-Type: ' . $contentType, [
                    'content_type' => $contentType,
                ], 'Content-Type')
                : CheckResult::warn('Content-Type header not found', [
                    'content_type' => null,
                ], 'Content-Type'),
        );
    }

    private function statusResult(int $statusCode, string $effectiveUrl): CheckResult
    {
        $metadata = [
            'status_code' => $statusCode,
            'effective_url' => $effectiveUrl,
        ];

        if ($statusCode >= 200 && $statusCode <= 299) {
            return CheckResult::ok("HTTP Status: {$statusCode}", $metadata, 'HTTP Status');
        }

        if ($statusCode >= 300 && $statusCode <= 399) {
            return CheckResult::warn("HTTP Status: {$statusCode}", $metadata, 'HTTP Status');
        }

        return CheckResult::fail("HTTP Status: {$statusCode}", $metadata, 'HTTP Status');
    }

    private function errorMessage(HttpError $error): string
    {
        return match ($error->type()) {
            HttpError::DNS => 'HTTP request failed: DNS error',
            HttpError::SSL => 'HTTP request failed: SSL error',
            HttpError::TIMEOUT => 'HTTP request failed: timeout',
            HttpError::CONNECTION => 'HTTP request failed: connection refused',
            default => 'HTTP request failed: cURL error',
        };
    }

    private function formatMilliseconds(float $milliseconds): string
    {
        if ($milliseconds === round($milliseconds)) {
            return (string) (int) $milliseconds . 'ms';
        }

        return rtrim(rtrim(number_format($milliseconds, 2, '.', ''), '0'), '.') . 'ms';
    }
}
