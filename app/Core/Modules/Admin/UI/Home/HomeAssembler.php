<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Home;

use Flute\Admin\UI\Schema\Component;

/**
 * Assembles registered home widgets into slot-grouped components: drops empty and gated widgets, sorts by priority.
 * Memoized per request: the actor is constant within one request. With a cache key the slots also live in the
 * app cache for a minute: the home reads dozens of aggregates and charts, none of which needs to be fresher.
 */
final class HomeAssembler
{
    /** @var array<string, list<Component>>|null */
    private static ?array $cache = null;

    private const TTL = 60;

    public function __construct(
        private HomeProviderRegistry $registry,
    ) {
    }

    /**
     * @return array<string, list<Component>> slot => Component[]
     */
    public function assemble(HomeActor $actor, ?string $cacheKey = null): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        if ($cacheKey !== null) {
            return self::$cache = cache()->callback($cacheKey, fn(): array => $this->build($actor), self::TTL);
        }

        return self::$cache = $this->build($actor);
    }

    /**
     * @return array<string, list<Component>>
     */
    private function build(HomeActor $actor): array
    {
        $widgets = [];
        foreach ($this->registry->all() as $provider) {
            foreach ($provider->widgets($actor) as $widget) {
                if (!$widget->passesWhen()) {
                    continue;
                }

                $permission = $widget->permission();
                if ($permission !== null && $permission !== '' && !$actor->can($permission)) {
                    continue;
                }

                $widgets[] = $widget;
            }
        }

        usort($widgets, static fn(HomeWidget $a, HomeWidget $b): int => $b->priority() <=> $a->priority());

        $slots = [];
        foreach ($widgets as $widget) {
            $slots[$widget->slot()][] = $widget->render();
        }

        return $slots;
    }

    /**
     * @internal
     */
    public static function resetForTesting(): void
    {
        self::$cache = null;
    }
}
