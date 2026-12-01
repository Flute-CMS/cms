<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Icons\Services\IconFinder;
use Flute\Core\Modules\Studio\Pickers\PickerCatalog;
use Flute\Core\Modules\Studio\Wire\StudioPickersSurface;
use Flute\Tests\Support\FluteTestCase;

final class StudioPickersSurfaceTest extends FluteTestCase
{
    public function test_pickers_are_closed_to_users_without_a_studio_right(): void
    {
        self::assertFalse($this->surface()->authorize($this->ctx([], [])));
        self::assertFalse($this->surface()->authorize($this->ctx([], ['admin'])));
    }

    public function test_either_studio_right_opens_the_pickers(): void
    {
        self::assertTrue($this->surface()->authorize($this->ctx([], ['sections.edit'])));
        self::assertTrue($this->surface()->authorize($this->ctx([], ['sections.theme'])));
    }

    public function test_every_picker_action_is_registered(): void
    {
        $actions = $this->surface()->actions($this->ctx([], ['sections.edit']));

        foreach (['icons', 'links', 'servers'] as $name) {
            self::assertNotNull($actions->get($name), $name);
        }
    }

    public function test_icon_search_answers_with_one_result_event(): void
    {
        $ctx = $this->ctx(['q' => 'star'], ['sections.edit']);
        $result = $this
            ->surface()
            ->actions($ctx)
            ->get('icons')
            ->run($ctx, static fn(): never => throw new \LogicException());
        $events = array_values(array_filter(
            $result->operations(),
            static fn(array $op): bool => ( $op['event'] ?? '' ) === StudioPickersSurface::EVENT,
        ));

        self::assertCount(1, $events);
        self::assertSame('icons', $events[0]['payload']['kind']);
        self::assertSame(['sl.linear.star'], array_column($events[0]['payload']['items'], 'path'));
    }

    /** @param list<string> $rights */
    private function ctx(array $input, array $rights): PageContext
    {
        return new PageContext($input, [], static fn(array $asked): bool => array_diff($asked, $rights) === []);
    }

    private function surface(): StudioPickersSurface
    {
        $finder = new class() extends IconFinder {
            public function __construct()
            {
            }

            public function getIconsInPackage(string $prefix, ?string $category = null): array
            {
                return ['linear.star', 'linear.home'];
            }

            public function loadFile(string $name): ?string
            {
                return '<svg></svg>';
            }
        };

        return new StudioPickersSurface(new PickerCatalog($finder));
    }
}
