<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Shell\ProductShell;
use Flute\Tests\Support\FluteTestCase;

/** Record pages light their list's nav row; exact matches and the bare Home stay exact. */
final class ProductShellActiveItemTest extends FluteTestCase
{
    private const GROUPS = [
        ['items' => [['href' => '/admin', 'also' => []]]],
        [
            'items' => [
                ['href' => '/admin/servers', 'also' => ['/admin/servers/import']],
                ['href' => '/admin/servers/groups', 'also' => []],
                ['href' => '/admin/players', 'also' => []],
            ],
        ],
        [
            'items' => [
                ['href' => '/admin/payment/gateways', 'also' => ['/admin/currency']],
                ['href' => '/admin/payment/invoices', 'also' => ['/admin/payment/chargebacks']],
            ],
        ],
    ];

    public function test_detail_pages_highlight_their_parent(): void
    {
        self::assertSame('/admin/payment/gateways', ProductShell::activeHref(
            self::GROUPS,
            '/admin/payment/gateways/12',
        ));
        self::assertSame('/admin/payment/invoices', ProductShell::activeHref(
            self::GROUPS,
            '/admin/payment/invoices/7',
        ));
        self::assertSame('/admin/servers', ProductShell::activeHref(self::GROUPS, '/admin/servers/3'));
        self::assertSame('/admin/players', ProductShell::activeHref(self::GROUPS, '/admin/players/user/5'));
    }

    public function test_exact_and_longest_match_win(): void
    {
        self::assertSame('/admin/servers/groups', ProductShell::activeHref(self::GROUPS, '/admin/servers/groups'));
        self::assertSame('/admin/servers/groups', ProductShell::activeHref(self::GROUPS, '/admin/servers/groups/4'));
        self::assertSame('/admin/payment/gateways', ProductShell::activeHref(self::GROUPS, '/admin/currency'));
        self::assertSame('/admin', ProductShell::activeHref(self::GROUPS, '/admin/'));
    }

    public function test_site_screens_light_their_sidebar_row(): void
    {
        $nav = ProductShell::navigation();

        self::assertSame('/admin/main-settings', ProductShell::activeHref($nav, '/admin/main-settings'));
        self::assertSame('/admin/modules', ProductShell::activeHref($nav, '/admin/marketplace'));
        self::assertSame('/admin/modules', ProductShell::activeHref($nav, '/admin/themes'));
    }

    public function test_a_row_leading_to_the_screen_wins_over_one_listing_it(): void
    {
        $groups = [
            ['items' => [['href' => '/admin', 'also' => ['/admin/analytics']]]],
            ['items' => [['href' => '/admin/analytics', 'also' => ['/admin/analytics/behavior']]]],
        ];

        self::assertSame('/admin/analytics', ProductShell::activeHref($groups, '/admin/analytics'));
        self::assertSame('/admin', ProductShell::activeHref([$groups[0]], '/admin/analytics'));
    }

    public function test_home_never_prefix_matches(): void
    {
        self::assertNull(ProductShell::activeHref(self::GROUPS, '/admin/unknown'));
        self::assertNull(ProductShell::activeHref(self::GROUPS, '/admin/serversx'));
    }

    public function test_a_row_with_the_url_filter_wins_over_its_bare_screen(): void
    {
        $groups = [[
            'items' => [
                ['href' => '/admin/inbox', 'also' => []],
                ['href' => '/admin/inbox?table_filters%5Bsource%5D=reports', 'also' => []],
            ],
        ]];

        self::assertSame('/admin/inbox?table_filters%5Bsource%5D=reports', ProductShell::activeHref(
            $groups,
            '/admin/inbox?page=2&table_filters%5Bsource%5D=reports',
        ));
        self::assertSame('/admin/inbox', ProductShell::activeHref($groups, '/admin/inbox?page=2'));
        self::assertSame('/admin/inbox', ProductShell::activeHref($groups, '/admin/inbox'));
    }
}
