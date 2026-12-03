<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Home;

use Flute\Admin\UI\Home\Contracts\HomeWidgetProvider;

/**
 * Ordered registry of home widget providers. One instance per container; it lives for the whole process, or registrations would be lost.
 */
final class HomeProviderRegistry
{
    /** @var list<HomeWidgetProvider> */
    private array $providers = [];

    /**
     * @deprecated use the container-resolved instance: app(HomeProviderRegistry::class)
     */
    public static function shared(): self
    {
        return app(self::class);
    }

    public static function withCore(): self
    {
        return ( new self() )->register(new CoreHomeProvider());
    }

    /** Registering the same provider class twice is a no-op: initialize() may re-run. */
    public function register(HomeWidgetProvider $provider): self
    {
        if (!$this->has($provider::class)) {
            $this->providers[] = $provider;
        }

        return $this;
    }

    /** @deprecated use register() */
    public function add(HomeWidgetProvider $provider): self
    {
        return $this->register($provider);
    }

    /** @param class-string<HomeWidgetProvider> $class */
    public function has(string $class): bool
    {
        return $this->get($class) !== null;
    }

    /** @param class-string<HomeWidgetProvider> $class */
    public function get(string $class): ?HomeWidgetProvider
    {
        foreach ($this->providers as $provider) {
            if ($provider::class === $class) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * @return list<HomeWidgetProvider>
     */
    public function all(): array
    {
        return $this->providers;
    }
}
