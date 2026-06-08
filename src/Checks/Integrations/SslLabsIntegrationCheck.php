<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Checks\Integrations;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Contracts\CheckInterface;
use LukmanSs\PhpDomainHealth\Http\CurlHttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpError;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Support\JsonDecoder;
use LukmanSs\PhpDomainHealth\Support\UrlNormalizer;

final class SslLabsIntegrationCheck implements CheckInterface
{
    public function __construct(
        private readonly HttpClient $client = new CurlHttpClient(),
    ) {
    }

    public function name(): string
    {
        return 'ssllabs';
    }

    public function run(string $url, CheckContext $context): CheckResult
    {
        if (!UrlNormalizer::isValid($url)) {
            return CheckResult::fail('SSL Labs skipped: URL is invalid', ['url' => $url], 'SSL Labs');
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (!is_string($host) || $host === '') {
            return CheckResult::fail('SSL Labs skipped: host not found', ['url' => $url], 'SSL Labs');
        }

        $endpoint = 'https://api.ssllabs.com/api/v3/analyze?host=' . rawurlencode($host) . '&publish=off&startNew=off&all=done';

        try {
            $response = $this->client->get($endpoint, [
                'timeout' => $context->timeout(),
                'include_body' => true,
            ]);
        } catch (HttpError $error) {
            return CheckResult::info('SSL Labs unavailable: ' . $error->type(), [
                'error_type' => $error->type(),
                'error_message' => $error->getMessage(),
            ], 'SSL Labs');
        }

        $decoded = JsonDecoder::decodeArray($response->body());
        $payload = $decoded['payload'];

        if ($payload === null) {
            return CheckResult::info('SSL Labs unavailable: invalid response', [
                'status_code' => $response->statusCode(),
                'json_error' => $decoded['error'],
            ], 'SSL Labs');
        }

        $status = is_string($payload['status'] ?? null) ? $payload['status'] : 'UNKNOWN';
        $grade = $payload['endpoints'][0]['grade'] ?? null;
        $metadata = ['status' => $status, 'grade' => is_string($grade) ? $grade : null];

        if (!is_string($grade)) {
            return CheckResult::info('SSL Labs status: ' . $status, $metadata, 'SSL Labs');
        }

        return str_starts_with($grade, 'A')
            ? CheckResult::ok('SSL Labs grade: ' . $grade, $metadata, 'SSL Labs')
            : CheckResult::warn('SSL Labs grade: ' . $grade, $metadata, 'SSL Labs');
    }
}
