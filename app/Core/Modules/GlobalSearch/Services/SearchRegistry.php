<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\GlobalSearch\Services;

use Flute\Core\Modules\GlobalSearch\Contracts\SearchProviderInterface;
use Flute\Core\Support\Concerns\DefersRegistration;

final class SearchRegistry
{
    use DefersRegistration;

    /**
     * @var array<string, SearchProviderInterface>
     */
    private array $providers = [];

    /** @param SearchProviderInterface|class-string<SearchProviderInterface> $provider */
    public function register(SearchProviderInterface|string $provider): void
    {
        $this->defer($provider, $this->admit(...));
    }

    private function admit(SearchProviderInterface $provider): void
    {
        $this->providers[$provider->getKey()] = $provider;
    }

    /** @deprecated use register() instead */
    public function registerProvider(SearchProviderInterface $provider): void
    {
        $this->register($provider);
    }

    public function has(string $key): bool
    {
        $this->settle($this->admit(...));

        return isset($this->providers[$key]);
    }

    /**
     * @return SearchProviderInterface[]
     */
    public function all(): array
    {
        $this->settle($this->admit(...));

        return array_values($this->providers);
    }

    public function get(string $key): ?SearchProviderInterface
    {
        $this->settle($this->admit(...));

        return $this->providers[$key] ?? null;
    }

    public function isProviderEnabled(string $key): bool
    {
        $provider = $this->get($key);
        if (!$provider) {
            return false;
        }

        $map = config('search.providers', []);
        if (is_array($map) && array_key_exists($key, $map)) {
            return filter_var($map[$key], FILTER_VALIDATE_BOOLEAN);
        }

        return $provider->isEnabledByDefault();
    }

    /**
     * @param string[]|null $onlyProviders
     *
     * @return SearchProviderInterface[]
     */
    public function enabled(?array $onlyProviders = null): array
    {
        $providers = $this->all();

        if ($onlyProviders !== null) {
            $onlyProviders = array_values(array_unique(array_filter(array_map(static fn($v) => is_string($v)
                ? trim($v)
                : '', $onlyProviders))));
            $providers = array_values(array_filter($providers, static fn(SearchProviderInterface $p) => in_array(
                $p->getKey(),
                $onlyProviders,
                true,
            )));
        }

        return array_values(array_filter($providers, fn(SearchProviderInterface $p) => $this->isProviderEnabled(
            $p->getKey(),
        )));
    }
}
