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

final class CloudflareIntegrationCheck implements CheckInterface
{
    public function __construct(
        private readonly HttpClient $client = new CurlHttpClient(),
    ) {
    }

    public function name(): string
    {
        return 'cloudflare';
    }

    public function run(string $url, CheckContext $context): CheckResult
    {
        if (!UrlNormalizer::isValid($url)) {
            return CheckResult::fail('Cloudflare skipped: URL is invalid', ['url' => $url], 'Cloudflare');
        }

        $config = $this->integrationConfig($context);
        $apiToken = $config['api_token'] ?? null;
        $zoneId = $config['zone_id'] ?? null;

        if (!is_string($apiToken) || $apiToken === '' || !is_string($zoneId) || $zoneId === '') {
            return CheckResult::info('Cloudflare skipped: api_token and zone_id are required', [
                'configured' => false,
            ], 'Cloudflare');
        }

        try {
            $response = $this->client->get('https://api.cloudflare.com/client/v4/zones/' . rawurlencode($zoneId), [
                'timeout' => $context->timeout(),
                'include_body' => true,
                'headers' => ['Authorization: Bearer ' . $apiToken],
            ]);
        } catch (HttpError $error) {
            return CheckResult::info('Cloudflare unavailable: ' . $error->type(), [
                'error_type' => $error->type(),
                'error_message' => $error->getMessage(),
            ], 'Cloudflare');
        }

        $decoded = JsonDecoder::decodeArray($response->body());
        $payload = $decoded['payload'];

        if ($payload === null) {
            return CheckResult::info('Cloudflare unavailable: invalid response', [
                'status_code' => $response->statusCode(),
                'json_error' => $decoded['error'],
            ], 'Cloudflare');
        }

        $success = (bool) ($payload['success'] ?? false);
        $zoneName = is_string($payload['result']['name'] ?? null) ? $payload['result']['name'] : 'unknown';

        return $success
            ? CheckResult::ok('Cloudflare zone found: ' . $zoneName, ['zone' => $zoneName], 'Cloudflare')
            : CheckResult::info('Cloudflare unavailable: API returned unsuccessful response', ['zone' => $zoneName], 'Cloudflare');
    }

    /**
     * @return array<string, mixed>
     */
    private function integrationConfig(CheckContext $context): array
    {
        $integrations = $context->option('integrations', []);

        return is_array($integrations) && is_array($integrations['cloudflare'] ?? null)
            ? $integrations['cloudflare']
            : [];
    }
}
