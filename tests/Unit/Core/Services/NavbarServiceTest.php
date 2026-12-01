<?php

declare(strict_types = 1);

namespace Flute\Core\Services {
    function user(): object
    {
        return $GLOBALS['navbar_service_user'];
    }

    function is_installed(): bool
    {
        return true;
    }

    if (!function_exists(__NAMESPACE__ . '\\is_performance')) {
        function is_performance(): bool
        {
            return false;
        }
    }
}

namespace Flute\Core\Navbar {
    if (!function_exists(__NAMESPACE__ . '\\url')) {
        function url(?string $path = null, array $params = []): string
        {
            return 'https://cms.test/' . ltrim((string) $path, '/');
        }
    }
}

namespace Flute\Tests\Unit\Core\Services {
    use Flute\Core\Database\Entities\NavbarItem;
    use Flute\Core\Navbar\NavbarItemFormat;
    use Flute\Core\Services\NavbarService;
    use Flute\Core\Support\Device;
    use Flute\Tests\Support\FluteTestCase;

    final class NavbarServiceTest extends FluteTestCase
    {
        protected function setUp(): void
        {
            $GLOBALS['navbar_service_user'] = new NavbarServiceUser(false, [], 0);
        }

        public function test_has_access_respects_guest_logged_in_and_device_visibility(): void
        {
            $desktopGuestService = $this->service('Mozilla/5.0 (Windows NT 10.0; Win64; x64)');

            $guestOnly = $this->item(1, 'Guest', 1);
            $guestOnly->visibleOnlyForGuests = true;

            $loggedOnly = $this->item(2, 'Account', 2);
            $loggedOnly->visibleOnlyForLoggedIn = true;

            $mobileOnly = $this->item(3, 'Mobile', 3);
            $mobileOnly->visibility = 'mobile';

            self::assertTrue($desktopGuestService->hasAccess($guestOnly));
            self::assertFalse($desktopGuestService->hasAccess($loggedOnly));
            self::assertFalse($desktopGuestService->hasAccess($mobileOnly));

            $GLOBALS['navbar_service_user'] = new NavbarServiceUser(true, [], 0);

            self::assertFalse($desktopGuestService->hasAccess($guestOnly));
            self::assertTrue($desktopGuestService->hasAccess($loggedOnly));
            self::assertTrue($this->service('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)')->hasAccess(
                $mobileOnly,
            ));
        }

        public function test_build_tree_filters_inaccessible_items_and_sorts_children(): void
        {
            $GLOBALS['navbar_service_user'] = new NavbarServiceUser(false, [], 0);
            $parent = $this->item(1, 'Parent', 10);
            $hidden = $this->item(2, 'Hidden', 1);
            $hidden->visibleOnlyForLoggedIn = true;
            $childB = $this->item(3, 'Child B', 20, $parent);
            $childA = $this->item(4, 'Child A', 10, $parent);

            $tree = $this->service('Mozilla/5.0 (Windows NT 10.0; Win64; x64)')->tree([
                $hidden,
                $parent,
                $childB,
                $childA,
            ]);

            self::assertSame(['Parent'], array_column($tree, 'title'));
            self::assertSame(['Child A', 'Child B'], array_column($tree[0]['children'], 'title'));
        }

        private function service(string $userAgent): TestableNavbarService
        {
            return new TestableNavbarService(new NavbarItemFormat(), new Device($userAgent, ''));
        }

        private function item(int $id, string $title, int $position, ?NavbarItem $parent = null): NavbarItem
        {
            $item = new NavbarItem();
            $item->id = $id;
            $item->title = $title;
            $item->url = '/' . strtolower(str_replace(' ', '-', $title));
            $item->icon = null;
            $item->new_tab = false;
            $item->position = $position;
            $item->visibility = 'all';
            $item->visibleOnlyForGuests = false;
            $item->visibleOnlyForLoggedIn = false;
            $item->roles = [];
            $item->parent = $parent;

            return $item;
        }
    }

    final class TestableNavbarService extends NavbarService
    {
        public function tree(array $items): array
        {
            return $this->buildTree($items);
        }
    }

    final class NavbarServiceUser
    {
        public function __construct(
            private readonly bool $loggedIn,
            private readonly array $roles,
            private readonly int $highestPriority,
        ) {
        }

        public function isLoggedIn(): bool
        {
            return $this->loggedIn;
        }

        public function hasRole(string $role): bool
        {
            return in_array($role, $this->roles, true);
        }

        public function getHighestPriority(): int
        {
            return $this->highestPriority;
        }
    }
}
