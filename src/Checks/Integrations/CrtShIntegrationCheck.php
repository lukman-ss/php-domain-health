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

final class CrtShIntegrationCheck implements CheckInterface
{
    public function __construct(
        private readonly HttpClient $client = new CurlHttpClient(),
    ) {
    }

    public function name(): string
    {
        return 'crtsh';
    }

    public function run(string $url, CheckContext $context): CheckResult
    {
        if (!UrlNormalizer::isValid($url)) {
            return CheckResult::fail('crt.sh skipped: URL is invalid', ['url' => $url], 'crt.sh');
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (!is_string($host) || $host === '') {
            return CheckResult::fail('crt.sh skipped: host not found', ['url' => $url], 'crt.sh');
        }

        try {
            $response = $this->client->get('https://crt.sh/?q=' . rawurlencode($host) . '&output=json', [
                'timeout' => $context->timeout(),
                'include_body' => true,
            ]);
        } catch (HttpError $error) {
            return CheckResult::info('crt.sh unavailable: ' . $error->type(), [
                'error_type' => $error->type(),
                'error_message' => $error->getMessage(),
            ], 'crt.sh');
        }

        $decoded = JsonDecoder::decodeArray($response->body());
        $payload = $decoded['payload'];

        if ($payload === null) {
            return CheckResult::info('crt.sh unavailable: invalid response', [
                'status_code' => $response->statusCode(),
                'json_error' => $decoded['error'],
            ], 'crt.sh');
        }

        return CheckResult::ok('crt.sh certificates found: ' . count($payload), [
            'certificate_count' => count($payload),
        ], 'crt.sh');
    }
}
