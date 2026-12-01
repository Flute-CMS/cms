<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI\Home;

use Flute\Admin\UI\Home\Contracts\HomeWidgetProvider;
use Flute\Admin\UI\Home\HomeActor;
use Flute\Admin\UI\Home\HomeAssembler;
use Flute\Admin\UI\Home\HomeProviderRegistry;
use Flute\Admin\UI\Home\HomeWidget;
use Flute\Admin\UI\Schema\Component;
use Flute\Tests\Support\FluteTestCase;

final class HomeAssemblerTest extends FluteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HomeAssembler::resetForTesting();
    }

    protected function tearDown(): void
    {
        HomeAssembler::resetForTesting();
        parent::tearDown();
    }

    public function test_sorts_by_priority_descending_within_a_slot(): void
    {
        $registry = ( new HomeProviderRegistry() )->add(new HomeAssemblerFakeProvider([
            self::widget('low', HomeWidget::SLOT_STATUS, null, 10),
            self::widget('high', HomeWidget::SLOT_STATUS, null, 90),
            self::widget('mid', HomeWidget::SLOT_STATUS, null, 50),
        ]));

        $slots = ( new HomeAssembler($registry) )->assemble(HomeActor::permissive());

        $ids = array_map(static fn(Component $c) => $c->getId(), $slots[HomeWidget::SLOT_STATUS]);
        $this->assertSame(['high', 'mid', 'low'], $ids);
    }

    public function test_drops_widgets_whose_when_is_false(): void
    {
        $registry = ( new HomeProviderRegistry() )->add(new HomeAssemblerFakeProvider([
            self::widget('shown', HomeWidget::SLOT_ATTENTION, null, 10, static fn(): bool => true),
            self::widget('hidden', HomeWidget::SLOT_ATTENTION, null, 20, static fn(): bool => false),
        ]));

        $slots = ( new HomeAssembler($registry) )->assemble(HomeActor::permissive());

        $ids = array_map(static fn(Component $c) => $c->getId(), $slots[HomeWidget::SLOT_ATTENTION]);
        $this->assertSame(['shown'], $ids);
    }

    public function test_filters_widgets_by_permission(): void
    {
        $registry = ( new HomeProviderRegistry() )->add(new HomeAssemblerFakeProvider([
            self::widget('public', HomeWidget::SLOT_STATUS, null, 10),
            self::widget('gated', HomeWidget::SLOT_STATUS, 'view-revenue', 20),
        ]));

        $actor = new HomeActor(static fn(string $cap): bool => $cap !== 'view-revenue');
        $slots = ( new HomeAssembler($registry) )->assemble($actor);

        $ids = array_map(static fn(Component $c) => $c->getId(), $slots[HomeWidget::SLOT_STATUS]);
        $this->assertSame(['public'], $ids);
    }

    public function test_groups_widgets_by_slot(): void
    {
        $registry = ( new HomeProviderRegistry() )->add(new HomeAssemblerFakeProvider([
            self::widget('s1', HomeWidget::SLOT_STATUS, null, 10),
            self::widget('a1', HomeWidget::SLOT_ATTENTION, null, 10),
            self::widget('s2', HomeWidget::SLOT_STATUS, null, 5),
        ]));

        $slots = ( new HomeAssembler($registry) )->assemble(HomeActor::permissive());

        $this->assertSame(
            ['s1', 's2'],
            array_map(static fn(Component $c) => $c->getId(), $slots[HomeWidget::SLOT_STATUS]),
        );
        $this->assertSame(
            ['a1'],
            array_map(static fn(Component $c) => $c->getId(), $slots[HomeWidget::SLOT_ATTENTION]),
        );
    }

    public function test_slot_is_absent_when_all_its_widgets_are_suppressed(): void
    {
        $registry = ( new HomeProviderRegistry() )->add(new HomeAssemblerFakeProvider([
            self::widget('gone', HomeWidget::SLOT_FEED, null, 10, static fn(): bool => false),
        ]));

        $slots = ( new HomeAssembler($registry) )->assemble(HomeActor::permissive());

        $this->assertArrayNotHasKey(HomeWidget::SLOT_FEED, $slots);
    }

    public function test_empty_permission_string_is_not_gated(): void
    {
        $registry = ( new HomeProviderRegistry() )->add(new HomeAssemblerFakeProvider([
            self::widget('open', HomeWidget::SLOT_STATUS, '', 10),
        ]));

        $actor = new HomeActor(static fn(string $cap): bool => false);
        $slots = ( new HomeAssembler($registry) )->assemble($actor);

        $this->assertArrayHasKey(HomeWidget::SLOT_STATUS, $slots);
    }

    private static function widget(
        string $id,
        string $slot,
        ?string $permission,
        int $priority,
        ?\Closure $when = null,
    ): HomeWidget {
        return HomeWidget::for($slot, $id, $permission, $priority, $when, static fn(): Component => Component::make(
            'card',
            $id,
        ));
    }
}

final class HomeAssemblerFakeProvider implements HomeWidgetProvider
{
    /**
     * @param list<HomeWidget> $widgets
     */
    public function __construct(
        private array $widgets,
    ) {
    }

    public function widgets(HomeActor $actor): array
    {
        return $this->widgets;
    }
}
