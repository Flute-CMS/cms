<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Renderer\ShellPlacement;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\Sections\ShellProbeSection;
use Flute\Tests\Support\Sections\TemplateProbeSection;

final class ShellPlacementTest extends FluteTestCase
{
    private static function frame(): \Closure
    {
        return static fn(string $key): mixed => ['header.layout' => 'side', 'header.sticky' => true][$key] ?? null;
    }

    private static function node(string $id, string $region = '', string $show = ''): array
    {
        return ['id' => $id, 'type' => 'probe.shell', 'settings' => ['region' => $region, 'show' => $show]];
    }

    public function test_regions_keep_order_and_default_to_start(): void
    {
        $out = ShellPlacement::regions([
            self::node('a', 'end'),
            self::node('b'),
            self::node('c', 'end'),
            self::node('d', 'nowhere'),
            'junk',
        ], self::frame());

        self::assertSame(['start', 'center', 'end', 'controls'], array_keys($out));
        self::assertSame(['b', 'd'], array_column($out['start'], 'id'));
        self::assertSame(['a', 'c'], array_column($out['end'], 'id'));
        self::assertSame([], $out['center']);
    }

    public function test_show_matches_frame_values(): void
    {
        $frame = self::frame();

        self::assertTrue(ShellPlacement::shows('', $frame));
        self::assertTrue(ShellPlacement::shows('header.layout=side', $frame));
        self::assertFalse(ShellPlacement::shows('header.layout=top', $frame));
        self::assertTrue(ShellPlacement::shows('header.layout!=top', $frame));
        self::assertTrue(ShellPlacement::shows('header.sticky=on', $frame));
        self::assertFalse(ShellPlacement::shows('unknown.key=x', $frame));
    }

    public function test_malformed_show_never_shows(): void
    {
        foreach (['header.layout==top', 'foo', '=top', 'header.layout=to p', 'Header.layout=top'] as $show) {
            self::assertFalse(ShellPlacement::shows($show, self::frame()), $show);
        }
        self::assertSame([], ShellPlacement::regions([self::node('x', 'end', 'foo')], self::frame())['end']);
    }

    public function test_wrap_is_light_and_drops_empty_output(): void
    {
        self::assertSame('', ShellPlacement::wrap('s_1', 'shell.logo', "  \n "));
        self::assertSame(
            '<div class="fs-shell fs-v-default" id="s_1" data-fs-id="s_1" data-fs-block="shell.logo" style="display:contents"><a>x</a></div>',
            ShellPlacement::wrap('s_1', 'shell.logo', '<a>x</a>'),
        );
        self::assertStringStartsWith('<div class="fs-shell fs-v-default" id="a&quot;b" data-fs-id="a&quot;b"', ShellPlacement::wrap(
            'a"b',
            'shell.logo',
            'x',
        ));
        self::assertStringStartsWith('<div class="fs-shell fs-v-footer" id="s_2"', ShellPlacement::wrap(
            's_2',
            'shell.logo',
            'x',
            true,
            'footer',
        ));
    }

    public function test_region_wrapper_boosts_only_when_asked(): void
    {
        $plain = ShellPlacement::region('shell.sidebar', 'end', '<b>x</b>', false);
        $boosted = ShellPlacement::region('shell.sidebar', 'center', '<b>x</b>', true);

        self::assertStringContainsString('data-fs-zone="shell.sidebar" data-fs-region="end"', $plain);
        self::assertStringNotContainsString('hx-boost', $plain);
        self::assertStringContainsString('hx-boost="true" hx-target="#main"', $boosted);
    }

    public function test_oob_marks_the_first_shell_wrapper(): void
    {
        $html = '<style>x</style>' . ShellPlacement::wrap('s_9', 'shell.crumbs', '<nav>c</nav>');

        self::assertStringContainsString(
            '<div hx-swap-oob="true" class="fs-shell fs-v-default" id="s_9"',
            ShellPlacement::oob($html),
        );
        self::assertSame(1, substr_count(ShellPlacement::oob($html . $html), 'hx-swap-oob'));
    }

    public function test_only_shell_and_misplaced(): void
    {
        $registry = new SectionRegistry();
        $registry->register(ShellProbeSection::class);
        $registry->register(TemplateProbeSection::class);
        $shell = self::node('a');
        $content = ['id' => 'b', 'type' => 'probe.tpl', 'settings' => []];

        self::assertTrue(ShellPlacement::onlyShell([$shell, ['id' => 'u', 'type' => 'gone.block']], $registry));
        self::assertFalse(ShellPlacement::onlyShell([$shell, $content], $registry));
        self::assertSame(
            ['sections.0', 'sections.1.children.0'],
            ShellPlacement::misplaced([$shell, $content + ['children' => [$shell]]], $registry),
        );
    }
}
