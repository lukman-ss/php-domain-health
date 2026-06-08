<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Checks;

use DOMDocument;
use DOMXPath;
use LukmanSs\PhpDomainHealth\CheckContext;
use LukmanSs\PhpDomainHealth\Contracts\CheckInterface;
use LukmanSs\PhpDomainHealth\Http\CurlHttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpError;
use LukmanSs\PhpDomainHealth\Results\CheckResult;
use LukmanSs\PhpDomainHealth\Results\ResultCollection;
use LukmanSs\PhpDomainHealth\Support\UrlNormalizer;

final class SeoBasicCheck implements CheckInterface
{
    private const DEFAULT_HTML_LIMIT_BYTES = 1048576;

    public function __construct(
        private readonly HttpClient $client = new CurlHttpClient(),
    ) {
    }

    public function name(): string
    {
        return 'seo';
    }

    public function run(string $url, CheckContext $context): CheckResult|ResultCollection
    {
        if (!UrlNormalizer::isValid($url)) {
            return CheckResult::fail('SEO check skipped: URL is invalid', [
                'url' => $url,
                'error_type' => 'invalid_url',
            ], 'SEO');
        }

        $results = new ResultCollection();
        $baseUrl = $this->originFrom($url);

        $robots = $this->fetchOptionalFile($baseUrl . '/robots.txt', $context);
        $results->add($this->fileResult('robots.txt', $robots));

        $sitemap = $this->fetchOptionalFile($baseUrl . '/sitemap.xml', $context);
        $results->add($this->fileResult('sitemap.xml', $sitemap));

        try {
            $response = $this->client->get($url, [
                'timeout' => $context->timeout(),
                'max_redirects' => (int) $context->option('max_redirects', 5),
                'user_agent' => (string) $context->option('user_agent', 'php-domain-health/0.1'),
                'include_body' => true,
            ]);
        } catch (HttpError $error) {
            $results->add(CheckResult::fail('SEO HTML check failed: ' . $this->errorLabel($error), [
                'url' => $url,
                'error_type' => $error->type(),
                'curl_code' => $error->curlCode(),
                'error_message' => $error->getMessage(),
            ], 'SEO HTML'));

            return $results;
        }

        $htmlLimit = (int) $context->option('seo_html_limit_bytes', self::DEFAULT_HTML_LIMIT_BYTES);
        $html = substr($response->body(), 0, max(1, $htmlLimit));
        $metadata = [
            'url' => $url,
            'effective_url' => $response->effectiveUrl(),
            'html_bytes_parsed' => strlen($html),
            'html_limited' => strlen($response->body()) > strlen($html),
        ];

        $tags = $this->parseHtml($html);
        $metadata['tags'] = $tags;

        $results->add($tags['canonical'] !== null
            ? CheckResult::ok('Canonical found: ' . $tags['canonical'], $metadata, 'Canonical')
            : CheckResult::info('Canonical not found', $metadata, 'Canonical'));
        $results->add($tags['title'] !== null
            ? CheckResult::ok('Title found: ' . $tags['title'], $metadata, 'Title')
            : CheckResult::warn('Title not found', $metadata, 'Title'));
        $results->add($tags['description'] !== null
            ? CheckResult::ok('Meta description found', $metadata, 'Meta description')
            : CheckResult::warn('Meta description not found', $metadata, 'Meta description'));
        $results->add($tags['h1'] !== null
            ? CheckResult::ok('H1 found: ' . $tags['h1'], $metadata, 'H1')
            : CheckResult::warn('H1 not found', $metadata, 'H1'));
        $results->add($tags['og_title'] !== null
            ? CheckResult::ok('og:title found: ' . $tags['og_title'], $metadata, 'og:title')
            : CheckResult::info('og:title not found', $metadata, 'og:title'));
        $results->add($tags['og_image'] !== null
            ? CheckResult::ok('og:image found: ' . $tags['og_image'], $metadata, 'og:image')
            : CheckResult::info('og:image not found', $metadata, 'og:image'));

        return $results;
    }

    /**
     * @return array{found: bool, status_code: int|null, error_type: string|null, error_message: string|null, url: string}
     */
    private function fetchOptionalFile(string $url, CheckContext $context): array
    {
        try {
            $response = $this->client->get($url, [
                'timeout' => $context->timeout(),
                'max_redirects' => (int) $context->option('max_redirects', 5),
                'user_agent' => (string) $context->option('user_agent', 'php-domain-health/0.1'),
                'include_body' => false,
            ]);

            return [
                'found' => $response->statusCode() >= 200 && $response->statusCode() <= 299,
                'status_code' => $response->statusCode(),
                'error_type' => null,
                'error_message' => null,
                'url' => $url,
            ];
        } catch (HttpError $error) {
            return [
                'found' => false,
                'status_code' => null,
                'error_type' => $error->type(),
                'error_message' => $error->getMessage(),
                'url' => $url,
            ];
        }
    }

    /**
     * @param array{found: bool, status_code: int|null, error_type: string|null, error_message: string|null, url: string} $file
     */
    private function fileResult(string $name, array $file): CheckResult
    {
        $metadata = [
            'url' => $file['url'],
            'status_code' => $file['status_code'],
            'error_type' => $file['error_type'],
            'error_message' => $file['error_message'],
        ];

        return $file['found']
            ? CheckResult::ok($name . ' found', $metadata, $name)
            : CheckResult::info($name . ' not found', $metadata, $name);
    }

    /**
     * @return array{canonical: string|null, title: string|null, description: string|null, h1: string|null, og_title: string|null, og_image: string|null}
     */
    private function parseHtml(string $html): array
    {
        $defaults = [
            'canonical' => null,
            'title' => null,
            'description' => null,
            'h1' => null,
            'og_title' => null,
            'og_image' => null,
        ];

        if (trim($html) === '') {
            return $defaults;
        }

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML($html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded) {
            return $defaults;
        }

        $xpath = new DOMXPath($document);

        return [
            'canonical' => $this->attribute($xpath, '//link[translate(@rel, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="canonical"]', 'href'),
            'title' => $this->text($xpath, '//title'),
            'description' => $this->attribute($xpath, '//meta[translate(@name, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="description"]', 'content'),
            'h1' => $this->text($xpath, '//h1'),
            'og_title' => $this->attribute($xpath, '//meta[translate(@property, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="og:title"]', 'content'),
            'og_image' => $this->attribute($xpath, '//meta[translate(@property, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="og:image"]', 'content'),
        ];
    }

    private function text(DOMXPath $xpath, string $query): ?string
    {
        $nodes = $xpath->query($query);

        if ($nodes === false || $nodes->length === 0) {
            return null;
        }

        $value = trim(preg_replace('/\s+/', ' ', $nodes->item(0)?->textContent ?? '') ?? '');

        return $value !== '' ? $value : null;
    }

    private function attribute(DOMXPath $xpath, string $query, string $attribute): ?string
    {
        $nodes = $xpath->query($query);

        if ($nodes === false || $nodes->length === 0) {
            return null;
        }

        $node = $nodes->item(0);
        $value = $node?->attributes?->getNamedItem($attribute)?->nodeValue;

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }

    private function originFrom(string $url): string
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT);

        return (is_string($scheme) ? $scheme : 'https') . '://'
            . (is_string($host) ? $host : '')
            . (is_int($port) ? ':' . $port : '');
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
