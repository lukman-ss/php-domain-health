<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth;

use LukmanSs\PhpDomainHealth\Checks\DnsCheck;
use LukmanSs\PhpDomainHealth\Checks\HostResolutionCheck;
use LukmanSs\PhpDomainHealth\Checks\HttpStatusCheck;
use LukmanSs\PhpDomainHealth\Checks\Integrations\CloudflareIntegrationCheck;
use LukmanSs\PhpDomainHealth\Checks\Integrations\CrtShIntegrationCheck;
use LukmanSs\PhpDomainHealth\Checks\Integrations\PageSpeedIntegrationCheck;
use LukmanSs\PhpDomainHealth\Checks\Integrations\SslLabsIntegrationCheck;
use LukmanSs\PhpDomainHealth\Checks\RedirectCheck;
use LukmanSs\PhpDomainHealth\Checks\SecurityHeadersCheck;
use LukmanSs\PhpDomainHealth\Checks\SeoBasicCheck;
use LukmanSs\PhpDomainHealth\Checks\SslExpiryCheck;
use LukmanSs\PhpDomainHealth\Checks\UrlValidityCheck;
use LukmanSs\PhpDomainHealth\Contracts\CheckInterface;

final class CheckRegistry
{
    /**
     * @var list<CheckInterface>
     */
    private array $checks = [];

    public function __construct(CheckInterface ...$checks)
    {
        $this->checks = array_values($checks);
    }

    public static function defaults(): self
    {
        return new self(
            new UrlValidityCheck(),
            new HostResolutionCheck(),
            new HttpStatusCheck(),
            new RedirectCheck(),
            new DnsCheck(),
            new SslExpiryCheck(),
            new SecurityHeadersCheck(),
            new SeoBasicCheck(),
        );
    }

    public static function forContext(CheckContext $context): self
    {
        $registry = self::defaults();
        $integrations = $context->option('integrations', []);

        if (!is_array($integrations)) {
            return $registry;
        }

        if (($integrations['pagespeed']['enabled'] ?? false) === true) {
            $registry->add(new PageSpeedIntegrationCheck());
        }

        if (($integrations['ssllabs']['enabled'] ?? false) === true) {
            $registry->add(new SslLabsIntegrationCheck());
        }

        if (($integrations['crtsh']['enabled'] ?? false) === true) {
            $registry->add(new CrtShIntegrationCheck());
        }

        if (($integrations['cloudflare']['enabled'] ?? false) === true) {
            $registry->add(new CloudflareIntegrationCheck());
        }

        return $registry;
    }

    public function add(CheckInterface $check): self
    {
        $this->checks[] = $check;

        return $this;
    }

    /**
     * @return list<CheckInterface>
     */
    public function all(): array
    {
        return $this->checks;
    }

    /**
     * @return list<CheckInterface>
     */
    public function enabled(CheckContext $context): array
    {
        return array_values(array_filter(
            $this->checks,
            static fn (CheckInterface $check): bool => $context->isCheckEnabled($check->name()),
        ));
    }
}
