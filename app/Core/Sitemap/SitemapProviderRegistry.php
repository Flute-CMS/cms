<?php

declare(strict_types = 1);

namespace Flute\Core\Sitemap;

use Flute\Core\Contracts\SitemapProvider;
use Flute\Core\Support\Concerns\DefersRegistration;

/**
 * In-memory, request-scoped registry of SitemapProvider instances.
 * Registering the same instance twice is idempotent.
 */
final class SitemapProviderRegistry
{
    use DefersRegistration;

    /** @var list<SitemapProvider> */
    private array $providers = [];

    /** @param SitemapProvider|class-string<SitemapProvider> $provider */
    public function register(SitemapProvider|string $provider): void
    {
        $this->defer($provider, $this->admit(...));
    }

    private function admit(SitemapProvider $provider): void
    {
        if (in_array($provider, $this->providers, true)) {
            return;
        }

        $this->providers[] = $provider;
    }

    /**
     * @return list<SitemapProvider>
     */
    public function all(): array
    {
        $this->settle($this->admit(...));

        return $this->providers;
    }
}
