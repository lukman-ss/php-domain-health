<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Tests\Config;

use LukmanSs\PhpDomainHealth\Config\ConfigError;
use LukmanSs\PhpDomainHealth\Config\ConfigLoader;
use PHPUnit\Framework\TestCase;

final class ConfigLoaderTest extends TestCase
{
    public function test_it_loads_php_config_with_multiple_targets_and_options(): void
    {
        $path = $this->tempFile('php');
        file_put_contents($path, <<<'PHP'
<?php

return [
    'urls' => [
        'https://example.com',
        ['url' => 'https://api.example.com', 'timeout' => 3],
    ],
    'timeout' => 9,
    'checks' => [
        'http' => true,
        'dns' => false,
        'ssl' => true,
    ],
    'thresholds' => [
        'ssl_expiry_warn_days' => 45,
    ],
            'missing_mx_is_warning' => true,
            'block_private_targets' => true,
            'integrations' => [
                'pagespeed' => ['enabled' => true, 'api_key' => 'key'],
                'ssllabs' => ['enabled' => false],
                'crtsh' => ['enabled' => true],
                'cloudflare' => ['enabled' => true, 'api_token' => 'token', 'zone_id' => 'zone'],
            ],
        ];
PHP);

        try {
            $config = (new ConfigLoader())->load($path);

            self::assertCount(2, $config->targets());
            self::assertSame('https://example.com', $config->targets()[0]->url());
            self::assertNull($config->targets()[0]->timeout());
            self::assertSame('https://api.example.com', $config->targets()[1]->url());
            self::assertSame(3, $config->targets()[1]->timeout());
            self::assertSame(9, $config->timeout());
            self::assertSame(['url_validity', 'http_status', 'ssl_expiry'], $config->enabledChecks());
            self::assertSame(45, $config->options()['ssl_expiry_warn_days']);
            self::assertTrue($config->options()['missing_mx_is_warning']);
            self::assertTrue($config->options()['block_private_targets']);
            self::assertTrue($config->options()['integrations']['pagespeed']['enabled']);
            self::assertSame('key', $config->options()['integrations']['pagespeed']['api_key']);
            self::assertFalse($config->options()['integrations']['ssllabs']['enabled']);
        } finally {
            unlink($path);
        }
    }

    public function test_it_loads_json_config(): void
    {
        $path = $this->tempFile('json');
        file_put_contents($path, json_encode([
            'urls' => ['example.com'],
            'checks' => ['url' => true],
        ]));

        try {
            $config = (new ConfigLoader())->load($path);

            self::assertSame('example.com', $config->targets()[0]->url());
            self::assertSame(['url_validity'], $config->enabledChecks());
        } finally {
            unlink($path);
        }
    }

    public function test_it_preserves_explicit_empty_enabled_checks(): void
    {
        $path = $this->tempFile('json');
        file_put_contents($path, json_encode([
            'urls' => ['example.com'],
            'checks' => [
                'http' => false,
                'dns' => false,
            ],
        ]));

        try {
            $config = (new ConfigLoader())->load($path);

            self::assertSame([], $config->enabledChecks());
            self::assertTrue($config->options()['checks_configured']);
        } finally {
            unlink($path);
        }
    }

    public function test_it_rejects_missing_urls(): void
    {
        $path = $this->tempFile('json');
        file_put_contents($path, json_encode(['timeout' => 5]));

        try {
            $this->expectException(ConfigError::class);
            $this->expectExceptionMessage('Config must define a non-empty urls array.');

            (new ConfigLoader())->load($path);
        } finally {
            unlink($path);
        }
    }

    public function test_it_rejects_unknown_checks(): void
    {
        $path = $this->tempFile('json');
        file_put_contents($path, json_encode([
            'urls' => ['example.com'],
            'checks' => ['unknown' => true],
        ]));

        try {
            $this->expectException(ConfigError::class);
            $this->expectExceptionMessage('Unknown check in config: unknown');

            (new ConfigLoader())->load($path);
        } finally {
            unlink($path);
        }
    }

    public function test_it_rejects_invalid_timeout(): void
    {
        $path = $this->tempFile('json');
        file_put_contents($path, json_encode([
            'urls' => ['example.com'],
            'timeout' => 0,
        ]));

        try {
            $this->expectException(ConfigError::class);
            $this->expectExceptionMessage('Config timeout must be an integer between 1 and 120.');

            (new ConfigLoader())->load($path);
        } finally {
            unlink($path);
        }
    }

    public function test_it_rejects_unknown_integrations(): void
    {
        $path = $this->tempFile('json');
        file_put_contents($path, json_encode([
            'urls' => ['example.com'],
            'integrations' => ['unknown' => ['enabled' => true]],
        ]));

        try {
            $this->expectException(ConfigError::class);
            $this->expectExceptionMessage('Unknown integration in config: unknown');

            (new ConfigLoader())->load($path);
        } finally {
            unlink($path);
        }
    }

    private function tempFile(string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'domain-health-config-');
        self::assertIsString($path);
        $target = $path . '.' . $extension;
        rename($path, $target);

        return $target;
    }
}
