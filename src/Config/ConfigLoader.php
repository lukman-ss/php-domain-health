<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Config;

final class ConfigLoader
{
    /**
     * @var array<string, string>
     */
    private const CHECK_MAP = [
        'url' => 'url_validity',
        'url_validity' => 'url_validity',
        'host' => 'host_resolution',
        'host_resolution' => 'host_resolution',
        'http' => 'http_status',
        'http_status' => 'http_status',
        'redirect' => 'redirect',
        'dns' => 'dns',
        'ssl' => 'ssl_expiry',
        'ssl_expiry' => 'ssl_expiry',
        'headers' => 'security_headers',
        'security_headers' => 'security_headers',
        'seo' => 'seo',
        'pagespeed' => 'pagespeed',
        'ssllabs' => 'ssllabs',
        'crtsh' => 'crtsh',
        'cloudflare' => 'cloudflare',
    ];

    public function load(string $path): DomainHealthConfig
    {
        if (!is_file($path)) {
            throw new ConfigError('Config file not found: ' . $path);
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $data = match ($extension) {
            'php' => $this->loadPhp($path),
            'json' => $this->loadJson($path),
            default => throw new ConfigError('Unsupported config file type. Use domain-health.php or domain-health.json.'),
        };

        return $this->fromArray($data);
    }

    /**
     * @return array<string, mixed>
     */
    private function loadPhp(string $path): array
    {
        $data = require $path;

        if (!is_array($data)) {
            throw new ConfigError('PHP config must return an array.');
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadJson(string $path): array
    {
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new ConfigError('Unable to read config file: ' . $path);
        }

        $data = json_decode($contents, true);

        if (!is_array($data)) {
            throw new ConfigError('JSON config must contain an object.');
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function fromArray(array $data): DomainHealthConfig
    {
        $timeout = $this->timeoutFrom($data['timeout'] ?? 10, 'timeout');
        $targets = $this->targetsFrom($data['urls'] ?? null);
        $enabledChecks = $this->enabledChecksFrom($data['checks'] ?? null);
        $options = $this->optionsFrom($data);

        return new DomainHealthConfig($targets, $timeout, $enabledChecks, $options);
    }

    /**
     * @param mixed $urls
     * @return list<ConfigTarget>
     */
    private function targetsFrom(mixed $urls): array
    {
        if (!is_array($urls) || $urls === []) {
            throw new ConfigError('Config must define a non-empty urls array.');
        }

        $targets = [];

        foreach ($urls as $index => $entry) {
            if (is_string($entry) && trim($entry) !== '') {
                $targets[] = new ConfigTarget($entry);
                continue;
            }

            if (is_array($entry)) {
                $url = $entry['url'] ?? null;

                if (!is_string($url) || trim($url) === '') {
                    throw new ConfigError('Config urls[' . $index . '] must define a non-empty url.');
                }

                $targets[] = new ConfigTarget($url, array_key_exists('timeout', $entry)
                    ? $this->timeoutFrom($entry['timeout'], 'urls[' . $index . '].timeout')
                    : null);
                continue;
            }

            throw new ConfigError('Config urls[' . $index . '] must be a string or object.');
        }

        return $targets;
    }

    /**
     * @param mixed $checks
     * @return list<string>
     */
    private function enabledChecksFrom(mixed $checks): array
    {
        if ($checks === null) {
            return [];
        }

        if (!is_array($checks)) {
            throw new ConfigError('Config checks must be an object.');
        }

        $enabled = [];

        foreach ($checks as $name => $enabledValue) {
            if (!is_string($name) || !array_key_exists($name, self::CHECK_MAP)) {
                throw new ConfigError('Unknown check in config: ' . (string) $name);
            }

            if (!is_bool($enabledValue)) {
                throw new ConfigError('Config checks.' . $name . ' must be boolean.');
            }

            if ($enabledValue) {
                $enabled[] = self::CHECK_MAP[$name];
            }
        }

        if ($enabled !== []) {
            array_unshift($enabled, 'url_validity');
            $enabled = array_values(array_unique($enabled));
        }

        return $enabled;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function optionsFrom(array $data): array
    {
        $options = [];
        $thresholds = $data['thresholds'] ?? [];

        if (array_key_exists('checks', $data)) {
            $options['checks_configured'] = true;
        }

        if ($thresholds !== [] && !is_array($thresholds)) {
            throw new ConfigError('Config thresholds must be an object.');
        }

        if (is_array($thresholds) && array_key_exists('ssl_expiry_warn_days', $thresholds)) {
            $options['ssl_expiry_warn_days'] = $this->positiveIntFrom(
                $thresholds['ssl_expiry_warn_days'],
                'thresholds.ssl_expiry_warn_days',
            );
        }

        foreach (['missing_mx_is_warning', 'fail_non_https_ssl', 'block_private_targets'] as $key) {
            if (array_key_exists($key, $data)) {
                if (!is_bool($data[$key])) {
                    throw new ConfigError('Config ' . $key . ' must be boolean.');
                }

                $options[$key] = $data[$key];
            }
        }

        if (array_key_exists('integrations', $data)) {
            $options['integrations'] = $this->integrationsFrom($data['integrations']);
        }

        return $options;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function integrationsFrom(mixed $integrations): array
    {
        if (!is_array($integrations)) {
            throw new ConfigError('Config integrations must be an object.');
        }

        $allowed = ['pagespeed', 'ssllabs', 'crtsh', 'cloudflare'];
        $normalized = [];

        foreach ($integrations as $name => $config) {
            if (!is_string($name) || !in_array($name, $allowed, true)) {
                throw new ConfigError('Unknown integration in config: ' . (string) $name);
            }

            if (!is_array($config)) {
                throw new ConfigError('Config integrations.' . $name . ' must be an object.');
            }

            $enabled = $config['enabled'] ?? false;

            if (!is_bool($enabled)) {
                throw new ConfigError('Config integrations.' . $name . '.enabled must be boolean.');
            }

            $normalized[$name] = $config;
            $normalized[$name]['enabled'] = $enabled;
        }

        return $normalized;
    }

    private function timeoutFrom(mixed $value, string $field): int
    {
        return $this->positiveIntFrom($value, $field, 120);
    }

    private function positiveIntFrom(mixed $value, string $field, int $max = PHP_INT_MAX): int
    {
        if (!is_int($value) || $value < 1 || $value > $max) {
            throw new ConfigError('Config ' . $field . ' must be an integer between 1 and ' . $max . '.');
        }

        return $value;
    }
}
