<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Support;

final class UrlNormalizer
{
    public static function normalize(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return $value;
        }

        if (str_starts_with($value, '//')) {
            return 'https:' . $value;
        }

        if (!preg_match('/^[a-z][a-z0-9+.-]*:\/\//i', $value)) {
            $value = 'https://' . $value;
        }

        return self::normalizeHost($value);
    }

    public static function isValid(string $url): bool
    {
        return self::invalidReason($url) === null;
    }

    public static function invalidReason(string $url): ?string
    {
        if ($url === '' || preg_match('/\s/', $url)) {
            return 'URL must not be empty or contain whitespace.';
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);

        if (!in_array($scheme, ['http', 'https'], true)) {
            return 'URL scheme must be http or https.';
        }

        if (!is_string($host) || $host === '') {
            return 'URL host is required.';
        }

        if (!self::hostIsValid($host)) {
            return 'URL host is invalid.';
        }

        return null;
    }

    public static function isPrivateOrLocalTarget(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (!is_string($host) || $host === '') {
            return false;
        }

        return self::isPrivateOrLocalHost($host);
    }

    public static function isPrivateOrLocalHost(string $host): bool
    {
        $host = trim($host, '[]');
        $lowerHost = strtolower($host);

        if (in_array($lowerHost, ['localhost', 'localhost.localdomain'], true)) {
            return true;
        }

        return self::isPrivateOrLocalAddress($host);
    }

    public static function isPrivateOrLocalAddress(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return !filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return !filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        return false;
    }

    private static function normalizeHost(string $url): string
    {
        $parts = parse_url($url);

        if ($parts === false || !isset($parts['host'])) {
            return $url;
        }

        $host = $parts['host'];
        $asciiHost = self::hostToAscii($host);

        if ($asciiHost === $host) {
            return $url;
        }

        return self::buildUrl($parts, $asciiHost);
    }

    private static function hostToAscii(string $host): string
    {
        $trimmedHost = trim($host, '[]');

        if (filter_var($trimmedHost, FILTER_VALIDATE_IP)) {
            return $host;
        }

        if (preg_match('/[^\x20-\x7E]/', $trimmedHost) !== 1) {
            return strtolower($trimmedHost);
        }

        $ascii = idn_to_ascii($trimmedHost, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);

        return is_string($ascii) && $ascii !== '' ? strtolower($ascii) : $host;
    }

    /**
     * @param array<string, mixed> $parts
     */
    private static function buildUrl(array $parts, string $host): string
    {
        $scheme = is_string($parts['scheme'] ?? null) ? $parts['scheme'] . '://' : '';
        $user = is_string($parts['user'] ?? null) ? $parts['user'] : '';
        $pass = is_string($parts['pass'] ?? null) ? ':' . $parts['pass'] : '';
        $auth = $user !== '' ? $user . $pass . '@' : '';
        $port = is_int($parts['port'] ?? null) ? ':' . $parts['port'] : '';
        $path = is_string($parts['path'] ?? null) ? $parts['path'] : '';
        $query = is_string($parts['query'] ?? null) ? '?' . $parts['query'] : '';
        $fragment = is_string($parts['fragment'] ?? null) ? '#' . $parts['fragment'] : '';

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $host = '[' . $host . ']';
        }

        return $scheme . $auth . $host . $port . $path . $query . $fragment;
    }

    private static function hostIsValid(string $host): bool
    {
        $host = trim($host, '[]');

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return true;
        }

        if ($host === 'localhost') {
            return true;
        }

        if (strlen($host) > 253 || str_starts_with($host, '.') || str_ends_with($host, '.')) {
            return false;
        }

        foreach (explode('.', $host) as $label) {
            if ($label === '' || strlen($label) > 63 || !preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/i', $label)) {
                return false;
            }
        }

        return true;
    }
}
