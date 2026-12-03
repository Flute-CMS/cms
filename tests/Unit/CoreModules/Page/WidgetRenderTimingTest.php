<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Page;

use Flute\Core\Modules\Page\Services\WidgetRenderTiming;
use Flute\Tests\Support\FluteTestCase;

final class WidgetRenderTimingTest extends FluteTestCase
{
    protected function setUp(): void
    {
        WidgetRenderTiming::reset();
    }

    protected function tearDown(): void
    {
        WidgetRenderTiming::reset();
    }

    public function test_timing_aggregates_times_and_counts_per_widget(): void
    {
        WidgetRenderTiming::add('Editor', 0.010);
        WidgetRenderTiming::add('Editor', 0.025);
        WidgetRenderTiming::add('Empty', 0.100);

        self::assertEqualsWithDelta(0.035, WidgetRenderTiming::all()['Editor'], 0.000001);
        self::assertEqualsWithDelta(0.100, WidgetRenderTiming::all()['Empty'], 0.000001);
        self::assertSame(['Editor' => 2, 'Empty' => 1], WidgetRenderTiming::counts());
        self::assertEqualsWithDelta(0.135, WidgetRenderTiming::getTotalTime(), 0.000001);
        self::assertSame(3, WidgetRenderTiming::getTotalCount());
    }

    public function test_reset_clears_static_timing_state_between_requests_or_tests(): void
    {
        WidgetRenderTiming::add('Editor', 0.010);

        WidgetRenderTiming::reset();

        self::assertSame([], WidgetRenderTiming::all());
        self::assertSame([], WidgetRenderTiming::counts());
        self::assertSame(0.0, WidgetRenderTiming::getTotalTime());
        self::assertSame(0, WidgetRenderTiming::getTotalCount());
    }
}
