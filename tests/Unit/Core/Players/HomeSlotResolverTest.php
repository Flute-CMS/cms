<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Players;

use Flute\Core\Players\Actor;
use Flute\Core\Players\Contracts\HomeWidgetProvider;
use Flute\Core\Players\HomeSlotResolver;
use Flute\Core\Players\HomeSlots;
use Flute\Core\Players\Values\HomeWidget;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use PHPUnit\Framework\TestCase;

class HomeSlotResolverTest extends TestCase
{
    public function test_filters_by_permission_when_and_sorts_by_priority(): void
    {
        $registry = new SurfaceRegistry(static fn(string $class): object => new $class());
        $registry->add(SurfaceKeys::ADMIN_WIDGET, new class implements HomeWidgetProvider {
            public function widgets(Actor $actor): array
            {
                return [
                    new HomeWidget(HomeSlots::STATUS, 'second', static fn(): string => 'b', '', 20),
                    new HomeWidget(HomeSlots::STATUS, 'first', static fn(): string => 'a', '', 10),
                    new HomeWidget(HomeSlots::STATUS, 'gated', static fn(): string => 'x', 'admin.secret', 5),
                    new HomeWidget(
                        HomeSlots::FEED,
                        'empty',
                        static fn(): string => 'y',
                        '',
                        10,
                        static fn(): bool => false,
                    ),
                    new HomeWidget('home.unknown', 'lost', static fn(): string => 'z'),
                ];
            }
        });

        $slots = ( new HomeSlotResolver($registry) )->resolve(Actor::guest());

        $this->assertSame(
            ['first', 'second'],
            array_map(static fn(HomeWidget $w): string => $w->id, $slots[HomeSlots::STATUS]),
        );
        $this->assertSame([], $slots[HomeSlots::FEED]);
        $this->assertArrayNotHasKey('home.unknown', $slots);
        $this->assertSame('a', ( $slots[HomeSlots::STATUS][0]->render )());
    }

    public function test_provider_failure_does_not_break_other_providers(): void
    {
        $registry = new SurfaceRegistry(static fn(string $class): object => new $class());
        $registry->add(SurfaceKeys::ADMIN_WIDGET, new class implements HomeWidgetProvider {
            public function widgets(Actor $actor): array
            {
                throw new \RuntimeException('boom');
            }
        });
        $registry->add(SurfaceKeys::ADMIN_WIDGET, new class implements HomeWidgetProvider {
            public function widgets(Actor $actor): array
            {
                return [new HomeWidget(HomeSlots::ACTIONS, 'ok', static fn(): string => 'ok')];
            }
        });

        $slots = ( new HomeSlotResolver($registry) )->resolve(Actor::guest());

        $this->assertCount(1, $slots[HomeSlots::ACTIONS]);
    }
}
