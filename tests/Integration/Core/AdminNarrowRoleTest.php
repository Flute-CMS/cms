<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Shell\ProductShell;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\PageInventory;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * `admin` alone opens only the shell: every screen that lets it in is listed here, each filtering by permission.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminNarrowRoleTest extends IntegrationTestCase
{
    private const NARROW = 'phpunit.narrow.write';

    /** Screens of the core that open for `admin` alone, with what keeps them empty for it. */
    private const OPEN_TO_EVERY_PANEL_USER = [
        '/admin' => 'home widgets ask HomeActor for their permission',
        '/admin/inbox' => 'every inbox source carries its permission',
        '/admin/notification-preferences' => 'the user\'s own preferences',
        '/admin/structure' => 'each zone needs admin.navigation.view / admin.footer.view',
        '/admin/structure/footer' => 'each zone needs admin.navigation.view / admin.footer.view',
    ];

    public function test_admin_plus_one_narrow_permission_opens_only_the_listed_core_screens(): void
    {
        $this->bootApp();
        $ctx = new PageContext(
            [],
            [],
            static fn(array $permissions): bool => array_diff($permissions, ['admin', self::NARROW]) === [],
        );

        $open = [];
        foreach (PageInventory::registeredPages() as $page) {
            if (str_starts_with($page['path'], 'app/Core/') && ( new $page['class']() )->authorize($ctx)) {
                $open[] = $page['route'];
            }
        }
        sort($open);

        self::assertSame(array_keys(self::OPEN_TO_EVERY_PANEL_USER), $open);
    }

    public function test_the_sidebar_of_a_narrow_role_lists_only_what_it_may_open(): void
    {
        $this->bootApp();
        $can = static fn(string $permission): bool => in_array($permission, ['admin', self::NARROW], true);

        $shown = [];
        foreach (ProductShell::navigationFor($can) as $group) {
            foreach ($group['items'] as $item) {
                $shown[$item['href']] = $item['permission'];
            }
        }

        self::assertNotSame([], $shown);
        self::assertSame([], array_diff(array_unique(array_values($shown)), ['admin', self::NARROW]));
        self::assertArrayNotHasKey('/admin/main-settings', $shown);
        self::assertArrayNotHasKey('/admin/players', $shown);
    }
}
