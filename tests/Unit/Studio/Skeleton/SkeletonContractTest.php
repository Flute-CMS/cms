<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Skeleton;

use Flute\Core\Modules\Studio\Components\ComponentMarkup;
use Flute\Core\Modules\Studio\Skeleton\SkeletonContract;
use Flute\Core\Modules\Studio\Skeleton\SkeletonRefused;
use Flute\Tests\Support\FluteTestCase;

final class SkeletonContractTest extends FluteTestCase
{
    public function test_requires_main(): void
    {
        $why = self::problem('{{&header}}{{&footer}}');

        self::assertSame('requires', $why?->reason);
        self::assertSame(['group' => 'main'], $why->params);
    }

    public function test_requires_satisfied_by_kept_part(): void
    {
        self::assertNull(self::problem('{{&header}}{{&main}}{{&footer}}'));
    }

    public function test_raw_sidebar_zone_needs_own_sidebar_id(): void
    {
        $why = self::problem('{{&main}}{{&zone:shell.sidebar}}');

        self::assertSame('requires', $why?->reason);
        self::assertSame(['group' => 'sidebar | #sidebar-nav'], $why->params);
        self::assertNull(self::problem('<aside id="sidebar-nav">{{&zone:shell.sidebar}}</aside>{{&main}}'));
    }

    public function test_requires_any_of_sidebar_or_id(): void
    {
        self::assertNull(self::problem('<aside id="sidebar-nav" data-sidebar>x</aside>{{&main}}'));
        self::assertNull(self::problem('{{&sidebar}}{{&main}}'));
    }

    public function test_part_placed_twice(): void
    {
        $why = self::problem('{{&main}}<div>{{&main}}</div>');

        self::assertSame('twice', $why?->reason);
        self::assertSame(['part' => 'main'], $why->params);
    }

    public function test_a_form_is_refused(): void
    {
        self::assertSame('form', self::problem('{{&main}}<form data-lx-form="a"><input name="a"></form>')?->reason);
    }

    public function test_part_and_its_zone_conflict(): void
    {
        $why = self::problem('{{&sidebar}}{{&main}}{{&zone:shell.sidebar}}');

        self::assertSame('zone_conflict', $why?->reason);
        self::assertSame(['part' => 'sidebar', 'zone' => 'shell.sidebar'], $why->params);

        $why = self::problem('{{&footer}}{{&main}}{{&zone:footer.blocks:end}}');
        self::assertSame(['part' => 'footer', 'zone' => 'footer.blocks'], $why?->params);
    }

    public function test_zone_and_its_region_conflict(): void
    {
        $why = self::problem('{{&main}}{{&zone:shell.header}}{{&zone:shell.header:center}}');

        self::assertSame('zone_conflict', $why?->reason);
        self::assertSame('shell.header', $why->params['zone']);
        self::assertNull(self::problem('{{&main}}{{&zone:shell.header:start}}{{&zone:shell.header:end}}'));
    }

    public function test_duplicate_id_refused(): void
    {
        $why = self::problem('<div id="sidebar-overlay"></div>{{&main}}<p id="sidebar-overlay"></p>');

        self::assertSame('twice', $why?->reason);
        self::assertSame(['part' => '#sidebar-overlay'], $why->params);
    }

    public function test_only_theme_ids_are_allowed(): void
    {
        $why = self::problem('<div id="main"></div>{{&main}}');

        self::assertSame('bad_id', $why?->reason);
        self::assertSame(['id' => 'main'], $why->params);
        self::assertSame('bad_id', self::problem('<div id="modals"></div>{{&main}}')?->reason);
    }

    public function test_a_drawing_names_its_own_parts_but_never_a_theme_element(): void
    {
        $logo = '<svg viewBox="0 0 8 8"><linearGradient id="%s"></linearGradient></svg>{{&main}}';

        self::assertNull(self::problem(sprintf($logo, 'logo-grad')));
        self::assertSame('bad_id', self::problem(sprintf($logo, 'sidebar-overlay'))?->reason);
    }

    public function test_kept_parts(): void
    {
        $spec = SkeletonThemes::spec();

        self::assertSame(['sidebar'], SkeletonContract::kept(['header', 'main'], $spec));
        self::assertSame([], SkeletonContract::kept(['main', 'zone:shell.sidebar:center'], $spec));
        self::assertSame([], SkeletonContract::kept(['sidebar', 'main'], $spec));
        // The template's own #sidebar-nav stands in for the drawer: appending it would duplicate the id.
        self::assertSame([], SkeletonContract::kept(['main'], $spec, self::clean('<aside id="sidebar-nav"></aside>')));
    }

    public function test_placed_ignores_parts_inside_attributes(): void
    {
        $clean = self::clean(
            '<a title="{{&sidebar}}" href="#">{{&main}}</a><div class="x">{{&zone:shell.header:start}}</div>',
        );

        self::assertSame(['main', 'zone:shell.header:start'], SkeletonContract::placed($clean));
        self::assertSame(['a', 'main'], SkeletonContract::placed('<p data-x=\'{{&b}}\'>{{&a}}</p>{{&main}}'));
    }

    private static function problem(string $template): ?SkeletonRefused
    {
        return SkeletonContract::problem(self::clean($template), SkeletonThemes::spec());
    }

    private static function clean(string $template): string
    {
        return ComponentMarkup::clean($template, SkeletonThemes::spec()->attributes());
    }
}
