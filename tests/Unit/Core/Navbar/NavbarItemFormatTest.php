<?php

declare(strict_types = 1);

namespace Flute\Core\Navbar {
    if (!function_exists(__NAMESPACE__ . '\\url')) {
        function url(?string $path = null, array $params = []): string
        {
            return 'https://cms.test/' . ltrim((string) $path, '/');
        }
    }
}

namespace Flute\Tests\Unit\Core\Navbar {
    use Flute\Core\Database\Entities\NavbarItem;
    use Flute\Core\Database\Entities\Role;
    use Flute\Core\Navbar\NavbarItemFormat;
    use Flute\Tests\Support\FluteTestCase;

    final class NavbarItemFormatTest extends FluteTestCase
    {
        public function test_format_applies_safe_defaults_for_nullable_fields(): void
        {
            $item = $this->navbarItem(id: 1, title: 'Home', url: null, icon: null, newTab: false);

            $formatted = ( new NavbarItemFormat() )->format($item, []);

            self::assertSame('#', $formatted['url']);
            self::assertSame('', $formatted['icon']);
            self::assertFalse($formatted['new_tab']);
            self::assertSame('_self', $formatted['target']);
            self::assertSame([], $formatted['children']);
            self::assertSame([], $formatted['roles']);
        }

        public function test_format_keeps_absolute_urls_and_marks_new_tab_target(): void
        {
            $item = $this->navbarItem(
                id: 2,
                title: 'Docs',
                url: 'https://docs.flute-cms.com/guides',
                icon: 'sl.linear.book',
                newTab: true,
            );
            $role = new Role();
            $role->name = 'admin';
            $item->roles = [$role];

            $formatted = ( new NavbarItemFormat() )->format($item, [['title' => 'Child']]);

            self::assertSame('https://docs.flute-cms.com/guides', $formatted['url']);
            self::assertSame('sl.linear.book', $formatted['icon']);
            self::assertTrue($formatted['new_tab']);
            self::assertSame('_blank', $formatted['target']);
            self::assertSame([['title' => 'Child']], $formatted['children']);
            self::assertSame(['admin'], $formatted['roles']);
        }

        public function test_format_expands_relative_urls_through_url_helper(): void
        {
            $item = $this->navbarItem(id: 3, title: 'Shop', url: '/shop', icon: null, newTab: false);

            $formatted = ( new NavbarItemFormat() )->format($item, []);

            self::assertSame('https://cms.test/shop', $formatted['url']);
        }

        private function navbarItem(int $id, string $title, ?string $url, ?string $icon, bool $newTab): NavbarItem
        {
            $item = new NavbarItem();
            $item->id = $id;
            $item->title = $title;
            $item->url = $url;
            $item->icon = $icon;
            $item->new_tab = $newTab;
            $item->children = [];
            $item->roles = [];

            return $item;
        }
    }
}
