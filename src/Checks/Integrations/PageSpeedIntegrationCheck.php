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

final class PageSpeedIntegrationCheck implements CheckInterface
{
    public function __construct(
        private readonly HttpClient $client = new CurlHttpClient(),
    ) {
    }

    public function name(): string
    {
        return 'pagespeed';
    }

    public function run(string $url, CheckContext $context): CheckResult
    {
        if (!UrlNormalizer::isValid($url)) {
            return CheckResult::fail('PageSpeed skipped: URL is invalid', ['url' => $url], 'PageSpeed Insights');
        }

        $config = $this->integrationConfig($context);
        $endpoint = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url=' . rawurlencode($url);

        if (is_string($config['api_key'] ?? null) && $config['api_key'] !== '') {
            $endpoint .= '&key=' . rawurlencode($config['api_key']);
        }

        try {
            $response = $this->client->get($endpoint, [
                'timeout' => $context->timeout(),
                'include_body' => true,
            ]);
        } catch (HttpError $error) {
            return CheckResult::info('PageSpeed unavailable: ' . $error->type(), [
                'error_type' => $error->type(),
                'error_message' => $error->getMessage(),
            ], 'PageSpeed Insights');
        }

        $decoded = JsonDecoder::decodeArray($response->body());
        $payload = $decoded['payload'];

        if ($payload === null) {
            return CheckResult::info('PageSpeed unavailable: invalid response', [
                'status_code' => $response->statusCode(),
                'json_error' => $decoded['error'],
            ], 'PageSpeed Insights');
        }

        $score = $payload['lighthouseResult']['categories']['performance']['score'] ?? null;

        if (!is_float($score) && !is_int($score)) {
            return CheckResult::info('PageSpeed unavailable: score not found', [
                'status_code' => $response->statusCode(),
            ], 'PageSpeed Insights');
        }

        $scorePercent = (int) round(((float) $score) * 100);
        $metadata = ['score' => $scorePercent];

        return $scorePercent >= 90
            ? CheckResult::ok('PageSpeed performance score: ' . $scorePercent, $metadata, 'PageSpeed Insights')
            : CheckResult::warn('PageSpeed performance score: ' . $scorePercent, $metadata, 'PageSpeed Insights');
    }

    /**
     * @return array<string, mixed>
     */
    private function integrationConfig(CheckContext $context): array
    {
        $integrations = $context->option('integrations', []);

        return is_array($integrations) && is_array($integrations['pagespeed'] ?? null)
            ? $integrations['pagespeed']
            : [];
    }
}
