<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Checks;

use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Contracts\CheckInterface;
use LukmanSs\PhpDomainHealth\Dns\DnsResolver;
use LukmanSs\PhpDomainHealth\Dns\NativeDnsResolver;
use LukmanSs\PhpDomainHealth\Http\CurlHttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpError;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\ResultCollection;
use LukmanSs\PhpDomainHealth\Support\UrlNormalizer;

final class RedirectCheck implements CheckInterface
{
    public function __construct(
        private readonly HttpClient $client = new CurlHttpClient(),
        private readonly DnsResolver $resolver = new NativeDnsResolver(),
    ) {
    }

    public function name(): string
    {
        return 'redirect';
    }

    public function run(string $url, CheckContext $context): CheckResult|ResultCollection
    {
        if (!UrlNormalizer::isValid($url)) {
            return CheckResult::fail('Redirect check skipped: URL is invalid', [
                'url' => $url,
                'error_type' => 'invalid_url',
            ], 'Redirect');
        }

        $maxRedirects = max(0, min(20, (int) $context->option('max_redirects', 5)));
        $chain = [$url];
        $currentUrl = $url;

        for ($redirects = 0; $redirects <= $maxRedirects; $redirects++) {
            try {
                $response = $this->client->get($currentUrl, [
                    'timeout' => $context->timeout(),
                    'max_redirects' => 1,
                    'user_agent' => (string) $context->option('user_agent', 'php-domain-health/0.1'),
                    'include_body' => false,
                    'follow_redirects' => false,
                ]);
            } catch (HttpError $error) {
                return CheckResult::fail('Redirect check failed: ' . $this->errorLabel($error), [
                    'url' => $currentUrl,
                    'chain' => $chain,
                    'error_type' => $error->type(),
                    'curl_code' => $error->curlCode(),
                    'error_message' => $error->getMessage(),
                ], 'Redirect');
            }

            $statusCode = $response->statusCode();
            $location = $response->firstHeader('location');

            if ($statusCode < 300 || $statusCode > 399 || $location === null) {
                return $this->resultsForChain($url, $chain);
            }

            $nextUrl = $this->resolveUrl($currentUrl, $location);

            if (!UrlNormalizer::isValid($nextUrl)) {
                return CheckResult::fail('Redirect target URL is invalid', [
                    'chain' => $chain,
                    'location' => $location,
                    'target_url' => $nextUrl,
                    'reason' => UrlNormalizer::invalidReason($nextUrl),
                    'status_code' => $statusCode,
                ], 'Redirect');
            }

            if ((bool) $context->option('block_private_targets', false) && $this->isPrivateOrLocalTarget($nextUrl)) {
                return CheckResult::fail('Redirect target is private or local', [
                    'chain' => $chain,
                    'location' => $location,
                    'target_url' => $nextUrl,
                    'status_code' => $statusCode,
                ], 'Redirect');
            }

            if (in_array($nextUrl, $chain, true)) {
                $chain[] = $nextUrl;

                return CheckResult::fail('Redirect loop detected', [
                    'chain' => $chain,
                    'final_url' => $nextUrl,
                    'status_code' => $statusCode,
                ], 'Redirect');
            }

            $chain[] = $nextUrl;

            if (count($chain) > $maxRedirects + 1) {
                return CheckResult::warn('Redirect: more than ' . $maxRedirects . ' redirects', [
                    'chain' => $chain,
                    'final_url' => $nextUrl,
                    'status_code' => $statusCode,
                    'max_redirects' => $maxRedirects,
                ], 'Redirect');
            }

            $currentUrl = $nextUrl;
        }

        return CheckResult::warn('Redirect: more than ' . $maxRedirects . ' redirects', [
            'chain' => $chain,
            'final_url' => end($chain) ?: $url,
            'max_redirects' => $maxRedirects,
        ], 'Redirect');
    }

    /**
     * @param list<string> $chain
     */
    private function resultsForChain(string $originalUrl, array $chain): ResultCollection
    {
        $finalUrl = $chain[array_key_last($chain)];
        $redirectCount = count($chain) - 1;
        $redirectMessage = $redirectCount === 0
            ? 'Redirect: no redirect needed'
            : 'Redirect: ' . $chain[0] . ' -> ' . $finalUrl;

        $redirectMetadata = [
            'chain' => $chain,
            'redirect_count' => $redirectCount,
            'final_url' => $finalUrl,
        ];

        $redirectResult = CheckResult::ok($redirectMessage, $redirectMetadata, 'Redirect');

        $finalUrlResult = $this->isHttps($finalUrl)
            ? CheckResult::ok('Final URL: ' . $finalUrl, $redirectMetadata, 'Final URL')
            : CheckResult::warn('Final URL not HTTPS: ' . $finalUrl, $redirectMetadata, 'Final URL');

        if ($this->isHttp($originalUrl) && $this->isHttps($finalUrl) && $redirectCount > 0) {
            $redirectResult = CheckResult::ok('Redirect: ' . $chain[0] . ' -> ' . $finalUrl, $redirectMetadata, 'Redirect');
        }

        return new ResultCollection($redirectResult, $finalUrlResult);
    }

    private function resolveUrl(string $baseUrl, string $location): string
    {
        $location = trim($location);

        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $location) === 1) {
            return $location;
        }

        $base = parse_url($baseUrl);
        $scheme = is_string($base['scheme'] ?? null) ? $base['scheme'] : 'https';
        $host = is_string($base['host'] ?? null) ? $base['host'] : '';
        $port = isset($base['port']) ? ':' . $base['port'] : '';
        $authority = $scheme . '://' . $host . $port;

        if (str_starts_with($location, '//')) {
            return $scheme . ':' . $location;
        }

        if (str_starts_with($location, '?')) {
            $path = is_string($base['path'] ?? null) && $base['path'] !== '' ? $base['path'] : '/';

            return $authority . $path . $location;
        }

        if (str_starts_with($location, '#')) {
            $path = is_string($base['path'] ?? null) && $base['path'] !== '' ? $base['path'] : '/';
            $query = is_string($base['query'] ?? null) ? '?' . $base['query'] : '';

            return $authority . $path . $query . $location;
        }

        if (str_starts_with($location, '/')) {
            return $authority . $this->normalizePathReference($location);
        }

        $path = is_string($base['path'] ?? null) ? $base['path'] : '/';
        $directory = substr($path, 0, (int) strrpos($path, '/') + 1);

        return $authority . $this->normalizePathReference($directory . $location);
    }

    private function isPrivateOrLocalTarget(string $url): bool
    {
        if (UrlNormalizer::isPrivateOrLocalTarget($url)) {
            return true;
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (!is_string($host) || $host === '') {
            return false;
        }

        foreach ([DNS_A => 'ip', DNS_AAAA => 'ipv6'] as $type => $key) {
            foreach ($this->resolver->records($host, $type) as $record) {
                if (isset($record[$key]) && is_string($record[$key]) && UrlNormalizer::isPrivateOrLocalAddress($record[$key])) {
                    return true;
                }
            }
        }

        return false;
    }

    private function normalizePathReference(string $reference): string
    {
        $parts = parse_url($reference);
        $path = is_string($parts['path'] ?? null) ? $parts['path'] : '';
        $query = is_string($parts['query'] ?? null) ? '?' . $parts['query'] : '';
        $fragment = is_string($parts['fragment'] ?? null) ? '#' . $parts['fragment'] : '';
        $isAbsolute = str_starts_with($path, '/');
        $trailingSlash = str_ends_with($path, '/');
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);
                continue;
            }

            $segments[] = $segment;
        }

        $normalized = ($isAbsolute ? '/' : '') . implode('/', $segments);

        if ($normalized === '') {
            $normalized = '/';
        }

        if ($trailingSlash && !str_ends_with($normalized, '/')) {
            $normalized .= '/';
        }

        return $normalized . $query . $fragment;
    }

    private function isHttp(string $url): bool
    {
        return parse_url($url, PHP_URL_SCHEME) === 'http';
    }

    private function isHttps(string $url): bool
    {
        return parse_url($url, PHP_URL_SCHEME) === 'https';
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
