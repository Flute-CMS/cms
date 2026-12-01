<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Data;

use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Navbar\NavbarItemFormat;

/**
 * Top-level menu items as a guest sees them; rows are shared, so NavbarService (per user) is not used.
 * Logged-in-only, role-gated and mobile-only items are left out.
 */
final class NavigationSource implements ComponentSource
{
    public function key(): string
    {
        return 'navigation';
    }

    public function label(): string
    {
        return 'Site menu';
    }

    public function description(): string
    {
        return 'top-level items of the site menu a guest sees, in menu order: title in the visitor\'s language, url (a group without its own page links to its first child), icon = an engine icon path for <i data-icon="{{icon}}">, new_tab "1" or ""';
    }

    public function params(): array
    {
        return [];
    }

    public function fields(): array
    {
        return ['title', 'url', 'icon', 'new_tab'];
    }

    public function rows(array $params, int $limit): array
    {
        return self::project(
            NavbarItem::query()->load(['roles', 'parent'])->orderBy('position', 'ASC')->fetchAll(),
            $limit,
        );
    }

    /**
     * @param iterable<mixed> $items every menu item, in menu order
     * @return list<array{title: string, url: string, icon: string, new_tab: string}>
     */
    public static function project(iterable $items, int $limit): array
    {
        $format = new NavbarItemFormat();
        $top = [];
        $firstChild = [];

        foreach ($items as $item) {
            if (!$item instanceof NavbarItem || !self::guestVisible($item)) {
                continue;
            }

            $row = $format->format($item, []);

            if ($item->parent === null) {
                $top[$item->id] = $row;
            } elseif ($row['url'] !== '#') {
                $firstChild[$item->parent->id] ??= $row['url'];
            }
        }

        $out = [];

        foreach (array_slice($top, 0, $limit, true) as $id => $row) {
            $out[] = [
                'title' => function_exists('transValue') ? transValue($row['title']) : (string) $row['title'],
                'url' => $row['url'] === '#' ? $firstChild[$id] ?? '#' : (string) $row['url'],
                'icon' => (string) $row['icon'],
                'new_tab' => $row['new_tab'] ? '1' : '',
            ];
        }

        return $out;
    }

    public static function guestVisible(NavbarItem $item): bool
    {
        return !$item->visibleOnlyForLoggedIn && $item->visibility !== 'mobile' && count($item->roles) === 0;
    }
}
