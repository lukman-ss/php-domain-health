<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Http;

use LukmanSs\PhpDomainHealth\Http\CurlHttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpClient;
use LukmanSs\PhpDomainHealth\Http\HttpError;
use PHPUnit\Framework\TestCase;

final class CurlHttpClientTest extends TestCase
{
    /**
     * @var resource|null
     */
    private static mixed $serverProcess = null;

    private static string $serverUrl = '';

    private static string $routerPath = '';

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$serverProcess)) {
            proc_terminate(self::$serverProcess);
            proc_close(self::$serverProcess);
        }

        if (self::$routerPath !== '' && is_file(self::$routerPath)) {
            unlink(self::$routerPath);
        }
    }

    public function test_it_implements_http_client_contract(): void
    {
        self::assertInstanceOf(HttpClient::class, new CurlHttpClient());
    }

    public function test_it_captures_status_headers_body_response_time_and_custom_headers(): void
    {
        $response = (new CurlHttpClient())->get($this->serverUrl('/headers'), [
            'headers' => ['X-Domain-Health-Test: custom-value'],
            'timeout' => 3,
        ]);

        self::assertSame(200, $response->statusCode());
        self::assertSame('ok', $response->firstHeader('x-domain-health-test'));
        self::assertSame('custom-value', $response->body());
        self::assertGreaterThanOrEqual(0.0, $response->responseTimeMs());
    }

    public function test_it_follows_redirects_and_records_chain(): void
    {
        $response = (new CurlHttpClient())->get($this->serverUrl('/redirect-one'), [
            'max_redirects' => 3,
            'timeout' => 3,
        ]);

        self::assertSame(200, $response->statusCode());
        self::assertSame($this->serverUrl('/headers'), $response->effectiveUrl());
        self::assertContains($this->serverUrl('/redirect-one'), $response->redirectChain());
        self::assertContains($this->serverUrl('/headers'), $response->redirectChain());
    }

    public function test_it_throws_typed_error_for_too_many_redirects(): void
    {
        $this->expectException(HttpError::class);

        try {
            (new CurlHttpClient())->get($this->serverUrl('/redirect-loop-a'), [
                'max_redirects' => 1,
                'timeout' => 3,
            ]);
        } catch (HttpError $error) {
            self::assertSame(HttpError::CURL, $error->type());

            throw $error;
        }
    }

    public function test_it_throws_typed_error_for_connection_refused(): void
    {
        $this->expectException(HttpError::class);

        try {
            (new CurlHttpClient())->get('http://127.0.0.1:' . $this->unusedPort(), [
                'timeout' => 1,
            ]);
        } catch (HttpError $error) {
            self::assertSame(HttpError::CONNECTION, $error->type());

            throw $error;
        }
    }

    public function test_it_throws_typed_error_for_timeout(): void
    {
        $this->expectException(HttpError::class);

        try {
            (new CurlHttpClient())->get($this->serverUrl('/slow'), [
                'timeout' => 1,
            ]);
        } catch (HttpError $error) {
            self::assertSame(HttpError::TIMEOUT, $error->type());

            throw $error;
        }
    }

    public function test_it_throws_typed_error_for_unresolvable_host(): void
    {
        $client = new CurlHttpClient();

        $this->expectException(HttpError::class);

        try {
            $client->get('http://domain-health-invalid.test', [
                'timeout' => 1,
                'max_redirects' => 1,
            ]);
        } catch (HttpError $error) {
            self::assertSame(HttpError::DNS, $error->type());

            throw $error;
        }
    }

    private function serverUrl(string $path): string
    {
        $this->ensureServerStarted();

        return self::$serverUrl . $path;
    }

    private function ensureServerStarted(): void
    {
        if (self::$serverUrl !== '') {
            return;
        }

        if (!function_exists('proc_open')) {
            self::markTestSkipped('proc_open is required for local HTTP server tests.');
        }

        $port = $this->unusedPort();
        self::$serverUrl = 'http://127.0.0.1:' . $port;
        self::$routerPath = sys_get_temp_dir() . '/domain-health-router-' . bin2hex(random_bytes(6)) . '.php';

        file_put_contents(self::$routerPath, <<<'PHP'
<?php

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';

if ($path === '/headers') {
    header('Content-Type: text/plain');
    header('X-Domain-Health-Test: ok');
    echo $_SERVER['HTTP_X_DOMAIN_HEALTH_TEST'] ?? 'missing';
    return;
}

if ($path === '/redirect-one') {
    header('Location: /headers', true, 302);
    return;
}

if ($path === '/redirect-loop-a') {
    header('Location: /redirect-loop-b', true, 302);
    return;
}

if ($path === '/redirect-loop-b') {
    header('Location: /redirect-loop-a', true, 302);
    return;
}

if ($path === '/slow') {
    sleep(2);
    echo 'slow';
    return;
}

echo 'ok';
PHP);

        $command = [
            PHP_BINARY,
            '-S',
            '127.0.0.1:' . $port,
            self::$routerPath,
        ];
        self::$serverProcess = proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', '/dev/null', 'w'],
        ], $pipes);

        if (!is_resource(self::$serverProcess)) {
            self::markTestSkipped('Unable to start local HTTP server.');
        }

        $this->waitForServer($port);
    }

    private function waitForServer(int $port): void
    {
        $deadline = microtime(true) + 5;

        while (microtime(true) < $deadline) {
            $socket = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.1);

            if (is_resource($socket)) {
                fclose($socket);
                return;
            }

            usleep(50000);
        }

        self::fail('Local HTTP server did not start.');
    }

    private function unusedPort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);

        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        self::assertIsString($name);

        return (int) substr(strrchr($name, ':'), 1);
    }
}
