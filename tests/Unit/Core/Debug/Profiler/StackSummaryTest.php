<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Debug\Profiler;

use Flute\Core\Debug\Profiler\Stack\StackSummary;
use Flute\Tests\Support\FluteTestCase;

final class StackSummaryTest extends FluteTestCase
{
    private const EDGES = [
        'main()' => ['ct' => 1, 'wt' => 100000],
        'main()==>Flute\\Core\\Foo::run' => ['ct' => 3, 'wt' => 60000],
        'Flute\\Core\\Foo::run==>bar_helper' => ['ct' => 2, 'wt' => 20000],
    ];

    private const EDGES_TOP = [
        'main()' => ['ct' => 1, 'wt' => 50000],
        'main()==>Flute\\Core\\Foo::run' => ['ct' => 1, 'wt' => 30000],
        'Flute\\Core\\Foo::run==>bar_helper' => ['ct' => 1, 'wt' => 5000],
        'main()==>wrapper' => ['ct' => 1, 'wt' => 4000],
        'wrapper==>inner' => ['ct' => 1, 'wt' => 4000],
    ];

    public function test_totals_take_the_wall_from_the_main_record(): void
    {
        $totals = StackSummary::totals(self::EDGES);

        self::assertSame(100000, $totals['wall']);
        self::assertSame(5, $totals['calls']);
        self::assertSame(3, $totals['functions']);
    }

    public function test_functions_split_inclusive_and_self_per_frame(): void
    {
        $functions = StackSummary::functions(self::EDGES);

        self::assertSame(60000, $functions['Flute\\Core\\Foo::run']['inclusive']);
        self::assertSame(40000, $functions['Flute\\Core\\Foo::run']['self']);
        self::assertSame(3, $functions['Flute\\Core\\Foo::run']['calls']);

        self::assertSame(20000, $functions['bar_helper']['self']);
        self::assertSame(2, $functions['bar_helper']['calls']);

        self::assertSame(100000, $functions['main()']['inclusive']);
        self::assertSame(40000, $functions['main()']['self']);
    }

    public function test_rollup_buckets_engine_admin_vendor_closures_and_compiled_code(): void
    {
        $edges = self::EDGES
        + [
            'main()==>Flute\\Admin\\Packages\\Server\\Pages\\ServerListPage::boot' => ['ct' => 1, 'wt' => 10000],
            'main()==>Illuminate\\View\\Engines\\CompilerEngine::evalCompiled' => ['ct' => 4, 'wt' => 8000],
            'main()==>Flute\\Core\\App::{closure}' => ['ct' => 1, 'wt' => 4000],
        ];
        $rollup = StackSummary::rollup($edges);

        self::assertArrayHasKey('engine (app)', $rollup);
        self::assertArrayHasKey('admin panel', $rollup);
        self::assertArrayHasKey('vendor/Illuminate', $rollup);
        self::assertArrayHasKey('closures', $rollup);
        self::assertArrayHasKey('global functions', $rollup);
        self::assertArrayHasKey('main', $rollup);

        self::assertSame(40000, $rollup['engine (app)']['self']);
        self::assertSame(10000, $rollup['admin panel']['self']);
        self::assertSame(8000, $rollup['vendor/Illuminate']['self']);
        self::assertSame(4000, $rollup['closures']['self']);
        self::assertSame(20000, $rollup['global functions']['self']);
    }

    public function test_top_sorts_by_self_and_skips_zero_self_rows(): void
    {
        $top = StackSummary::top(self::EDGES_TOP, 'self', 10);

        self::assertSame('Flute\\Core\\Foo::run', $top[0]['function']);
        self::assertSame(50.0, $top[0]['self_pct']);
        self::assertNotContains('wrapper', array_column($top, 'function'));

        $inclusive = StackSummary::top(self::EDGES_TOP, 'inclusive', 10);
        self::assertSame('main()', $inclusive[0]['function']);
    }

    public function test_shorten_keeps_two_segments_the_method_and_closures(): void
    {
        self::assertSame(
            'Engines\\CompilerEngine::evalCompiled',
            StackSummary::shorten('Illuminate\\View\\Engines\\CompilerEngine::evalCompiled'),
        );
        self::assertSame('Core\\App::{closure}', StackSummary::shorten('Flute\\Core\\App::{closure}'));
        self::assertSame('bar_helper', StackSummary::shorten('bar_helper'));
        self::assertSame('main()', StackSummary::shorten('main()'));
    }
}
