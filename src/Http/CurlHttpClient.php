<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Http;

use CurlHandle;

final class CurlHttpClient implements HttpClient
{
    private const DEFAULT_USER_AGENT = 'php-domain-health/0.1';

    /**
     * @param array<string, mixed> $options
     */
    public function get(string $url, array $options = []): HttpResponse
    {
        $timeout = $this->integerOption($options, 'timeout', 10);
        $maxRedirects = $this->integerOption($options, 'max_redirects', 5);
        $userAgent = $this->stringOption($options, 'user_agent', self::DEFAULT_USER_AGENT);
        $includeBody = (bool) ($options['include_body'] ?? true);
        $followRedirects = (bool) ($options['follow_redirects'] ?? true);
        $requestHeaders = is_array($options['headers'] ?? null) ? $options['headers'] : [];

        $handle = curl_init($url);

        if (!$handle instanceof CurlHandle) {
            throw new HttpError(HttpError::CURL, 'Unable to initialize cURL.');
        }

        $headers = [];
        $redirectChain = [$url];

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_FOLLOWLOCATION => $followRedirects,
            CURLOPT_MAXREDIRS => $maxRedirects,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_USERAGENT => $userAgent,
            CURLOPT_HEADERFUNCTION => $this->headerCollector($headers, $redirectChain),
        ]);

        if ($requestHeaders !== []) {
            curl_setopt($handle, CURLOPT_HTTPHEADER, array_values(array_filter(
                $requestHeaders,
                static fn (mixed $header): bool => is_string($header) && $header !== '',
            )));
        }

        if (!$includeBody) {
            curl_setopt($handle, CURLOPT_NOBODY, true);
        }

        $body = curl_exec($handle);
        $curlCode = curl_errno($handle);

        if ($curlCode !== 0) {
            $message = curl_error($handle);
            curl_close($handle);

            throw HttpError::fromCurl($curlCode, $message);
        }

        $statusCode = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $effectiveUrl = (string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
        $responseTimeMs = round(((float) curl_getinfo($handle, CURLINFO_TOTAL_TIME)) * 1000, 2);

        curl_close($handle);

        if ($effectiveUrl !== '' && end($redirectChain) !== $effectiveUrl) {
            $redirectChain[] = $effectiveUrl;
        }

        return new HttpResponse(
            url: $url,
            effectiveUrl: $effectiveUrl !== '' ? $effectiveUrl : $url,
            statusCode: $statusCode,
            headers: $headers,
            body: is_string($body) ? $body : '',
            responseTimeMs: $responseTimeMs,
            redirectChain: $redirectChain,
        );
    }

    /**
     * @param array<string, list<string>> $headers
     * @param list<string> $redirectChain
     */
    private function headerCollector(array &$headers, array &$redirectChain): callable
    {
        return static function (CurlHandle $handle, string $line) use (&$headers, &$redirectChain): int {
            $trimmed = trim($line);

            if ($trimmed === '') {
                return strlen($line);
            }

            if (preg_match('/^HTTP\/\d(?:\.\d)?\s+\d{3}/i', $trimmed) === 1) {
                $effectiveUrl = (string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);

                if ($effectiveUrl !== '' && end($redirectChain) !== $effectiveUrl) {
                    $redirectChain[] = $effectiveUrl;
                }

                $headers = [];

                return strlen($line);
            }

            $parts = explode(':', $trimmed, 2);

            if (count($parts) !== 2) {
                return strlen($line);
            }

            $name = strtolower(trim($parts[0]));
            $value = trim($parts[1]);

            if ($name !== '') {
                $headers[$name][] = $value;
            }

            return strlen($line);
        };
    }

    /**
     * @param array<string, mixed> $options
     */
    private function integerOption(array $options, string $key, int $default): int
    {
        $value = $options[$key] ?? $default;

        if (!is_int($value)) {
            return $default;
        }

        return max(1, $value);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function stringOption(array $options, string $key, string $default): string
    {
        $value = $options[$key] ?? $default;

        if (!is_string($value) || trim($value) === '') {
            return $default;
        }

        return $value;
    }
}
