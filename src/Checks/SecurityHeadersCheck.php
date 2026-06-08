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

final class SecurityHeadersCheck implements CheckInterface
{
    /**
     * @var array<string, array{name: string, required: bool}>
     */
    private const HEADERS = [
        'strict-transport-security' => ['name' => 'Strict-Transport-Security', 'required' => true],
        'content-security-policy' => ['name' => 'Content-Security-Policy', 'required' => true],
        'x-frame-options' => ['name' => 'X-Frame-Options', 'required' => true],
        'x-content-type-options' => ['name' => 'X-Content-Type-Options', 'required' => true],
        'referrer-policy' => ['name' => 'Referrer-Policy', 'required' => false],
        'permissions-policy' => ['name' => 'Permissions-Policy', 'required' => false],
    ];

    public function __construct(
        private readonly HttpClient $client = new CurlHttpClient(),
    ) {
    }

    public function name(): string
    {
        return 'security_headers';
    }

    public function run(string $url, CheckContext $context): CheckResult|ResultCollection
    {
        if (!UrlNormalizer::isValid($url)) {
            return CheckResult::fail('Security headers check skipped: URL is invalid', [
                'url' => $url,
                'error_type' => 'invalid_url',
            ], 'Security Headers');
        }

        try {
            $response = $this->client->get($url, [
                'timeout' => $context->timeout(),
                'max_redirects' => (int) $context->option('max_redirects', 5),
                'user_agent' => (string) $context->option('user_agent', 'php-domain-health/0.1'),
                'include_body' => false,
            ]);
        } catch (HttpError $error) {
            return CheckResult::fail('Security headers check failed: ' . $this->errorLabel($error), [
                'url' => $url,
                'error_type' => $error->type(),
                'curl_code' => $error->curlCode(),
                'error_message' => $error->getMessage(),
            ], 'Security Headers');
        }

        $headers = $this->securityHeadersFrom($response->headers());
        $metadata = [
            'url' => $url,
            'effective_url' => $response->effectiveUrl(),
            'headers' => $headers,
        ];
        $results = new ResultCollection();

        foreach (self::HEADERS as $key => $definition) {
            $headerName = $definition['name'];
            $value = $headers[$key] ?? null;

            if ($value !== null) {
                $results->add(CheckResult::ok($headerName . ' found', $metadata, $headerName));
                continue;
            }

            $message = 'Missing ' . $headerName;
            $results->add($definition['required']
                ? CheckResult::warn($message, $metadata, $headerName)
                : CheckResult::info($message, $metadata, $headerName));
        }

        return $results;
    }

    /**
     * @param array<string, list<string>> $headers
     * @return array<string, string>
     */
    private function securityHeadersFrom(array $headers): array
    {
        $securityHeaders = [];

        foreach (self::HEADERS as $key => $definition) {
            if (($headers[$key] ?? []) !== []) {
                $securityHeaders[$key] = implode(', ', $headers[$key]);
            }
        }

        return $securityHeaders;
    }

    private function errorLabel(HttpError $error): string
    {
        return match ($error->type()) {
            HttpError::DNS => 'DNS error',
            HttpError::SSL => 'SSL error',
            HttpError::TIMEOUT => 'timeout',
            HttpError::CONNECTION => 'connection refused',
            default => 'cURL error',
        };
    }
}
