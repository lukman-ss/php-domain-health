<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Http;

use LukmanSs\PhpDomainHealth\Http\HttpResponse;
use PHPUnit\Framework\TestCase;

final class HttpResponseTest extends TestCase
{
    public function test_it_exposes_response_data(): void
    {
        $response = new HttpResponse(
            url: 'https://example.com',
            effectiveUrl: 'https://www.example.com',
            statusCode: 200,
            headers: [
                'content-type' => ['text/html; charset=UTF-8'],
                'set-cookie' => ['a=1', 'b=2'],
            ],
            body: '<html></html>',
            responseTimeMs: 123.45,
            redirectChain: ['https://example.com', 'https://www.example.com'],
        );

        self::assertSame('https://example.com', $response->url());
        self::assertSame('https://www.example.com', $response->effectiveUrl());
        self::assertSame(200, $response->statusCode());
        self::assertSame(['text/html; charset=UTF-8'], $response->header('Content-Type'));
        self::assertSame('text/html; charset=UTF-8', $response->firstHeader('content-type'));
        self::assertSame(['a=1', 'b=2'], $response->header('set-cookie'));
        self::assertSame('<html></html>', $response->body());
        self::assertSame(123.45, $response->responseTimeMs());
        self::assertSame(['https://example.com', 'https://www.example.com'], $response->redirectChain());
    }
}
