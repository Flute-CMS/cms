<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

use Flute\Core\Players\Contracts\HomeWidgetProvider;
use Flute\Core\Players\Values\HomeWidget;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

final class HomeSlotResolver
{
    public function __construct(
        private readonly SurfaceRegistry $registry,
    ) {
    }

    /** @return array<string, list<HomeWidget>> */
    public function resolve(Actor $actor): array
    {
        $slots = array_fill_keys(HomeSlots::ALL, []);

        $can = static fn(string $permission): bool => $actor->can($permission);

        foreach ($this->registry->providersAs(
            SurfaceKeys::ADMIN_WIDGET,
            HomeWidgetProvider::class,
            $can,
        ) as $provider) {
            $widgets = [];
            try {
                $widgets = $provider->widgets($actor);
            } catch (Throwable $e) {
                if (function_exists('logs')) {
                    logs()->warning('Home widget provider failed: ' . $e->getMessage(), [
                        'provider' => $provider::class,
                    ]);
                }
            }

            foreach ($widgets as $widget) {
                if (!$widget instanceof HomeWidget || !isset($slots[$widget->slot])) {
                    continue;
                }
                if (!$actor->can($widget->permission)) {
                    continue;
                }
                if ($widget->when !== null && !( $widget->when )()) {
                    continue;
                }
                $slots[$widget->slot][] = $widget;
            }
        }

        foreach ($slots as $slot => $widgets) {
            usort($widgets, static fn(HomeWidget $a, HomeWidget $b): int => $a->priority <=> $b->priority);
            $slots[$slot] = $widgets;
        }

        return $slots;
    }
}
